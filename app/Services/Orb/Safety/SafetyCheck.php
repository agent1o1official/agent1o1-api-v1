<?php

declare(strict_types=1);

namespace App\Services\Orb\Safety;

use App\Ai\Agents\Orb\SafetyReviewerAgent;
use App\Data\Ai\AiCallRequest;
use App\Data\Runtime\ActionPreview;
use App\Enums\Orb\ThreadKind;
use App\Enums\Runtime\MessageRole;
use App\Models\Orb\Rule;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runtime\Message;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Ai\UntrustedContent;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

/**
 * A separate check of an important action against what the member asked for, in their own words and rules, so text from a web page or an email can't answer a decision card or set off an action.
 *
 * It fails cautious: a check that can't run means the member is asked.
 *
 * @phpstan-type Verdict array{level: 'clear'|'caution'|'block', reasons: list<string>}
 */
final readonly class SafetyCheck
{
    private const int REQUESTS = 8;

    private const int CHARS = 1500;

    public function __construct(
        private AiCalls $calls,
        private WorkspaceModels $models,
    ) {}

    /**
     * Check one action.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return Verdict
     */
    public function review(Session $session, string $tool, array $arguments, ActionPreview $preview): array
    {
        $action = json_encode(['action' => $tool, 'title' => $preview->title, 'destination' => $preview->destination, 'recipients' => $preview->recipients, 'content' => $preview->contentPreview, 'arguments' => $arguments], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';

        try {
            $outcome = $this->calls->run(
                new AiCallRequest($session->workspace, 'orb_safety_check', userId: $session->user_id, model: $this->models->default($session->workspace_id)->slug ?? config()->string('orb.model_catalog'), reason: 'Safety check'),
                fn (array $providers): StructuredAgentResponse => new SafetyReviewerAgent()->prompt(SafetyReviewerAgent::promptFor($this->requests($session), $this->rules($session), UntrustedContent::wrap('proposed_action', Str::limit($action, 4000))), provider: $providers),
            );
            $answer = $outcome->result->toArray();
        } catch (Throwable $e) {
            report($e);

            return ['level' => 'caution', 'reasons' => ['The safety check couldn\'t run, so this needs your decision.']];
        }

        $level = Cast::string($answer['level'] ?? '');
        $reasons = array_slice(array_values(array_filter(Cast::strings(is_array($answer['reasons'] ?? null) ? $answer['reasons'] : []))), 0, 5);

        return ['level' => in_array($level, ['clear', 'caution', 'block'], true) ? $level : 'caution', 'reasons' => $reasons];
    }

    /** Get what the member asked, in their own words: their recent messages, and the task they set when this is a task's chat. */
    private function requests(Session $session): string
    {
        // A task run's prompt carries webhook payloads and meeting invitations, which are other people's words.
        $runs = Turn::query()->where('session_id', $session->id)->whereNotNull('run_id')->select('id');
        $lines = Message::query()->where('session_id', $session->id)->where('role', MessageRole::User)
            ->where(fn (Builder $query): Builder => $query->whereNull('turn_id')->orWhereNotIn('turn_id', $runs))
            ->latest()->latest('id')->limit(self::REQUESTS)->pluck('content')->reverse()
            ->map(fn (mixed $content): string => '- '.Str::limit(Cast::string($content), self::CHARS))->values()->all();
        $thread = Thread::query()->find($session->host_id);

        if ($thread instanceof Thread && $thread->kind === ThreadKind::Task) {
            $task = Task::query()->where('thread_id', $thread->id)->first();
            array_unshift($lines, '- The task they set: '.Str::limit(trim(($task->title ?? '').'. '.($task->instructions ?? '')), self::CHARS));
        }

        return $lines === [] ? '(nothing yet)' : implode("\n", $lines);
    }

    /** Get the member's standing rules. */
    private function rules(Session $session): string
    {
        return Rule::query()->where('workspace_id', $session->workspace_id)->where('user_id', $session->user_id)->where('enabled', true)->get()->map(fn (Rule $rule): string => "- ({$rule->effect->value}) {$rule->description}")->implode("\n");
    }
}
