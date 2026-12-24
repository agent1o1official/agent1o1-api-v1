<?php

declare(strict_types=1);

namespace App\Services\Agents\Evaluations;

use App\Actions\Notifications\SendNotification;
use App\Ai\Agents\Agents\ConversationScorerAgent;
use App\Data\Ai\AiCallRequest;
use App\Enums\Agents\ScoreGrade;
use App\Enums\Runtime\MessageRole;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentScore;
use App\Models\Agents\AgentScoringSettings;
use App\Models\Runtime\Message;
use App\Notifications\Agents\AgentChatNeedsAttention;
use App\Services\Agents\AgentHost;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\UntrustedContent;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\StructuredAgentResponse;

/**
 * Score a conversation and keep the result; owners and admins hear when it failed something set to alert.
 *
 * The model reports what it saw; the grade follows from that in code, so the same findings always get the same grade.
 */
final readonly class ConversationScorer
{
    private const int MAX_TRANSCRIPT_CHARS = 100_000;

    public function __construct(
        private AiCalls $calls,
        private AgentHost $host,
        private CreditGate $creditGate,
        private SendNotification $notify,
    ) {}

    /** Score it. */
    public function score(AgentConversation $conversation): AgentScore
    {
        $conversation->loadMissing(['agent', 'workspace']);
        $agent = $conversation->agent;
        $settings = AgentScoringSettings::query()->firstOrNew(['agent_id' => $agent->id]);
        $this->creditGate->assertCanSpend($conversation->workspace);

        $found = $this->calls->run(
            new AiCallRequest($conversation->workspace, 'agent_scoring', model: $this->host->modelFor($agent->workspace_id, $settings->model_catalog_id ?? $agent->model_catalog_id), reason: 'Agent conversation scoring'),
            fn (array $providers): StructuredAgentResponse => new ConversationScorerAgent()->prompt($this->prompt($conversation, $settings), provider: $providers),
        )->result->toArray();

        $criteria = $this->criteria($found, $settings);
        $sentiment = $settings->sentiment_enabled ? Cast::string($found['sentiment'] ?? 'neutral') : null;
        $outcome = Cast::string($found['outcome'] ?? 'unknown');
        $values = $this->values($found, $settings);

        $score = AgentScore::query()->updateOrCreate(['conversation_id' => $conversation->id], [
            'workspace_id' => $conversation->workspace_id,
            'agent_id' => $agent->id,
            'grade' => $this->grade($criteria, $settings, $sentiment, $outcome),
            'outcome' => $outcome,
            'sentiment' => $sentiment,
            'summary' => Str::limit(Cast::string($found['summary'] ?? ''), 1000),
            'criteria' => $criteria,
            'tags' => array_values(array_intersect(array_column($settings->tags ?? [], 'name'), Cast::strings(is_array($found['tags'] ?? null) ? $found['tags'] : []))),
            'data' => $values,
            'scored_at' => now(),
        ]);

        if ($score->grade === ScoreGrade::NeedsAttention) {
            $this->notify->handle($conversation->workspace->ownersAndAdmins(), new AgentChatNeedsAttention($score->setRelation('agent', $agent)));
        }

        return $score;
    }

    /**
     * Keep the findings on criteria that are set.
     *
     * @param  array<array-key, mixed>  $found
     *
     * @return list<array{key: string, result: string, reason: string}>
     */
    private function criteria(array $found, AgentScoringSettings $settings): array
    {
        $keys = array_column($settings->criteria ?? [], 'key');
        $kept = [];

        foreach (Cast::rows($found['criteria'] ?? []) as $result) {
            if (in_array($result['key'] ?? null, $keys, true)) {
                $kept[] = ['key' => Cast::string($result['key']), 'result' => Cast::string($result['result'] ?? 'unknown'), 'reason' => Cast::string($result['reason'] ?? '')];
            }
        }

        return $kept;
    }

    /**
     * Keep the values picked out for data points that are set, each read as its data point's type.
     *
     * @param  array<array-key, mixed>  $found
     *
     * @return array<string, string|int|float|bool|null>
     */
    private function values(array $found, AgentScoringSettings $settings): array
    {
        $types = array_column(array_map(fn (array $point): array => ['key' => $point['key'], 'type' => $point['data_type'] ?? 'string'], $settings->data_points ?? []), 'type', 'key');
        $values = [];

        foreach (Cast::rows($found['data'] ?? []) as $row) {
            $key = $row['key'] ?? null;

            if (is_string($key) && isset($types[$key])) {
                $values[$key] = $this->typed($row['value'] ?? null, $types[$key]);
            }
        }

        return $values;
    }

    /** Read a picked-out value as a data point's type, or null when it isn't one. */
    private function typed(mixed $value, string $type): string|int|float|bool|null
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return match ($type) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            'integer' => filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
            'number' => filter_var($value, FILTER_VALIDATE_FLOAT, FILTER_NULL_ON_FAILURE),
            default => $value,
        };
    }

    /**
     * Grade it: a failed criterion set to alert needs attention, any other failure a look.
     *
     * @param  list<array{key: string, result: string, reason: string}>  $criteria
     */
    private function grade(array $criteria, AgentScoringSettings $settings, ?string $sentiment, string $outcome): ScoreGrade
    {
        $failed = array_column(array_filter($criteria, fn (array $result): bool => $result['result'] === 'failure'), 'key');
        $alerts = array_column(array_filter($settings->criteria ?? [], fn (array $criterion): bool => $criterion['alert']), 'key');

        return match (true) {
            array_intersect($failed, $alerts) !== [] => ScoreGrade::NeedsAttention,
            $failed !== [], $outcome === 'failure', $settings->sentiment_affects_grade && $sentiment === 'negative' => ScoreGrade::NeedsReview,
            default => ScoreGrade::Pass,
        };
    }

    /** Describe the agent, what to look for, and the conversation. */
    private function prompt(AgentConversation $conversation, AgentScoringSettings $settings): string
    {
        $transcript = Message::query()->current()->where('session_id', $conversation->runtime_session_id)->whereIn('role', [MessageRole::User, MessageRole::Assistant])->oldest()->oldest('id')->get()
            ->map(fn (Message $message): string => "{$message->role->value}: {$message->content}")->implode("\n");
        $list = fn (?array $items): string => $items === null || $items === [] ? '(none)' : (json_encode($items, JSON_UNESCAPED_UNICODE) ?: '(none)');

        return "Agent: {$conversation->agent->name}".($conversation->agent->description === null ? '' : " - {$conversation->agent->description}")
            ."\n\nCriteria: {$list($settings->criteria)}"
            .($settings->sentiment_enabled ? ($settings->sentiment_guidance === null ? '' : "\n\nHow to judge sentiment: {$settings->sentiment_guidance}") : "\n\nSentiment isn't scored here: answer neutral.")
            ."\n\nTags: {$list($settings->tags)}\n\nData points: {$list($settings->data_points)}\n\nThe conversation:\n"
            .UntrustedContent::wrap('conversation', Str::limit($transcript, self::MAX_TRANSCRIPT_CHARS));
    }
}
