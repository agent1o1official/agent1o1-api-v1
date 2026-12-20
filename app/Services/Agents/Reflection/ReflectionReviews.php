<?php

declare(strict_types=1);

namespace App\Services\Agents\Reflection;

use App\Actions\Agents\ApplyReflection;
use App\Actions\Notifications\SendNotification;
use App\Ai\Agents\Agents\ReflectionReviewerAgent;
use App\Data\Ai\AiCallRequest;
use App\Enums\Agents\AgentToolKind;
use App\Enums\Agents\ConversationSource;
use App\Enums\Agents\ReflectionRunStatus;
use App\Enums\Agents\ReflectionStatus;
use App\Enums\Agents\ReflectionType;
use App\Enums\Runtime\MessageRole;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Agents\ReflectionNotApplicable;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentReflection;
use App\Models\Agents\AgentReflectionRun;
use App\Models\Agents\AgentReflectionSettings;
use App\Models\Auth\User;
use App\Models\Runtime\Message;
use App\Models\Skills\Skill;
use App\Notifications\Agents\AgentReflectionsReady;
use App\Notifications\Agents\AgentReviewSkipped;
use App\Services\Agents\AgentHost;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\Calls\FailureMessage;
use App\Services\Ai\UntrustedContent;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

/**
 * Review an agent's conversations since its last review and record the improvements they support.
 *
 * One model call sees the transcripts, the agent's instructions and skills,
 * and earlier proposals. Support is counted in code from the conversations a
 * proposal cites, so a model can't claim more than it read; a proposal needs
 * two. Eval cases aren't reviewed. Only a completed review moves the window,
 * so a skipped or failed one leaves its conversations for the next. A review
 * is skipped while the workspace is out of credits.
 *
 * With auto-apply on, a confident proposal backed by at least three
 * conversations is applied at once, but only when every one of them was a
 * member's own (testing, Orb, a trigger or a playbook): what customers write
 * on channels or through the API can't change an agent without review.
 */
final readonly class ReflectionReviews
{
    private const int MIN_SUPPORT = 2;

    private const int AUTO_APPLY_MIN_SUPPORT = 3;

    private const int AUTO_APPLY_MIN_CONFIDENCE = 75;

    private const array OUTSIDE_SOURCES = [ConversationSource::Channel, ConversationSource::Api];

    private const int MAX_CONVERSATIONS = 50;

    private const int MAX_TRANSCRIPT_CHARS = 200_000;

    private const int MAX_MESSAGE_CHARS = 2000;

    private const int PAST_PROPOSALS = 30;

    public function __construct(
        private AiCalls $calls,
        private AgentHost $host,
        private SendNotification $notify,
        private ApplyReflection $apply,
        private CreditGate $creditGate,
    ) {}

    /** Fail an agent's reviews still running, when their job died, and get how many failed. */
    public function failRunning(string $agentId, string $error): int
    {
        return AgentReflectionRun::query()->where('agent_id', $agentId)->where('status', ReflectionRunStatus::Running)
            ->update(['status' => ReflectionRunStatus::Failed, 'error' => $error, 'finished_at' => now()]);
    }

    /** Fail reviews still running since before a time, and get how many failed. */
    public function failStuck(CarbonInterface $before): int
    {
        return AgentReflectionRun::query()->where('status', ReflectionRunStatus::Running)->where('started_at', '<', $before)
            ->update(['status' => ReflectionRunStatus::Failed, 'error' => 'The review never finished.', 'finished_at' => now()]);
    }

    /** Review the agent now. */
    public function run(Agent $agent, ?User $user = null): AgentReflectionRun
    {
        $settings = AgentReflectionSettings::query()->firstOrCreate(['agent_id' => $agent->id]);
        $run = AgentReflectionRun::query()->create(['workspace_id' => $agent->workspace_id, 'agent_id' => $agent->id, 'triggered_by' => $user?->id, 'started_at' => now()]);
        $until = now();
        $conversations = $this->conversations($agent, $settings);

        if ($conversations->count() < $settings->min_conversations) {
            $run->update(['status' => ReflectionRunStatus::Skipped, 'conversations_count' => $conversations->count(), 'skip_reason' => "Only {$conversations->count()} new conversations; the review waits for {$settings->min_conversations}.", 'finished_at' => now()]);

            if ($settings->notify_on_skip) {
                $this->notify->handle($this->managers($agent), new AgentReviewSkipped($run->load('agent')));
            }

            return $run;
        }

        try {
            $this->creditGate->assertCanSpend($agent->workspace);
        } catch (InsufficientCredits) {
            $run->update(['status' => ReflectionRunStatus::Skipped, 'conversations_count' => $conversations->count(), 'skip_reason' => 'The workspace is out of credits; the review waits until it has more.', 'finished_at' => now()]);

            return $run;
        }

        try {
            $proposals = $this->ask($agent, $run, $settings, $conversations);
            $saved = $this->save($agent, $run, $proposals, Cast::strings($conversations->modelKeys()));
        } catch (Throwable $e) {
            report($e);
            $run->update(['status' => ReflectionRunStatus::Failed, 'conversations_count' => $conversations->count(), 'error' => FailureMessage::for($e), 'finished_at' => now()]);

            return $run;
        }

        $run->update(['status' => ReflectionRunStatus::Completed, 'conversations_count' => $conversations->count(), 'reflections_count' => $saved, 'finished_at' => now()]);
        $settings->update(['reviewed_until' => $until]);

        if ($settings->auto_apply) {
            $this->applyConfident($run, $conversations);
        }

        if ($saved > 0) {
            $this->notify->handle($this->managers($agent), new AgentReflectionsReady($run->load('agent')));
        }

        return $run;
    }

    /**
     * Apply the review's proposals that are confident, well supported and backed only by members' own conversations.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, AgentConversation>  $conversations
     */
    private function applyConfident(AgentReflectionRun $run, Collection $conversations): void
    {
        $outside = Cast::strings($conversations->filter(fn (AgentConversation $conversation): bool => in_array($conversation->source, self::OUTSIDE_SOURCES, true))->modelKeys());

        foreach ($run->reflections()->with(['agent.creator', 'agent.workspace.owner', 'targetSkill'])->where('status', ReflectionStatus::Pending)->get() as $reflection) {
            $evidence = Cast::strings($reflection->evidence ?? []);

            if ($reflection->type === ReflectionType::ToolAccess || $reflection->confidence < self::AUTO_APPLY_MIN_CONFIDENCE || $reflection->support_count < self::AUTO_APPLY_MIN_SUPPORT || array_intersect($evidence, $outside) !== []) {
                continue;
            }

            try {
                $this->apply->handle($reflection);
            } catch (ReflectionNotApplicable) {
                continue;
            }
        }
    }

    /**
     * Get the members who manage the agent's workspace's agents.
     *
     * @return Collection<int, User>
     */
    private function managers(Agent $agent): Collection
    {
        return $agent->workspace->members()->with('user')->get()->map->user->filter(fn (?User $member): bool => $member instanceof User && $agent->workspace->allows($member, Permission::AgentManage))->values();
    }

    /**
     * Get the conversations since the last review, newest first, leaving out eval cases.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, AgentConversation>
     */
    private function conversations(Agent $agent, AgentReflectionSettings $settings): \Illuminate\Database\Eloquent\Collection
    {
        return AgentConversation::query()
            ->where('agent_id', $agent->id)
            ->where('source', '!=', ConversationSource::Eval)
            ->whereNotNull('last_message_at')
            ->when($settings->reviewed_until !== null, fn (Builder $query): Builder => $query->where('last_message_at', '>', $settings->reviewed_until))
            ->latest('last_message_at')
            ->limit(self::MAX_CONVERSATIONS)
            ->get();
    }

    /**
     * Ask the reviewer, charged to the review.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, AgentConversation>  $conversations
     *
     * @return list<array<string, mixed>>
     */
    private function ask(Agent $agent, AgentReflectionRun $run, AgentReflectionSettings $settings, Collection $conversations): array
    {
        $outcome = $this->calls->run(
            new AiCallRequest($agent->workspace, 'agent_reflection', model: $this->host->modelFor($agent->workspace_id, $agent->model_catalog_id), chargedFor: $run, reason: 'Agent reflection'),
            fn (array $providers): StructuredAgentResponse => new ReflectionReviewerAgent()->prompt($this->prompt($agent, $settings, $conversations), provider: $providers),
        );

        return Cast::rows($outcome->result->toArray()['reflections'] ?? []);
    }

    /**
     * Describe the agent and its conversations for the reviewer.
     *
     * @param  Collection<int, AgentConversation>  $conversations
     */
    private function prompt(Agent $agent, AgentReflectionSettings $settings, Collection $conversations): string
    {
        $skills = $this->skills($agent)->map(fn (Skill $skill): string => "- {$skill->slug}: {$skill->name}\n".Str::limit($skill->instructions ?? '', 1500))->implode("\n");
        $past = AgentReflection::query()->where('agent_id', $agent->id)->whereIn('status', [ReflectionStatus::Pending, ReflectionStatus::Dismissed])->latest()->limit(self::PAST_PROPOSALS)->get()
            ->map(fn (AgentReflection $reflection): string => "- [{$reflection->status->value}] {$reflection->type->value}: {$reflection->title}")->implode("\n");
        $budget = intdiv(self::MAX_TRANSCRIPT_CHARS, max(1, $conversations->count()));
        $transcripts = $conversations->map(fn (AgentConversation $conversation): string => UntrustedContent::wrap("conversation:{$conversation->id}", Str::limit($this->transcript($conversation), $budget)))->implode("\n\n");

        return "Agent: {$agent->name}\n\nIts instructions:\n".($agent->instructions ?? '(none)')
            ."\n\nIts skills:\n".($skills === '' ? '(none)' : $skills)
            ."\n\nEarlier proposals:\n".($past === '' ? '(none)' : $past)
            .(filled($settings->extra_instructions) ? "\n\nThe owner asks you to focus on:\n{$settings->extra_instructions}" : '')
            ."\n\nConversations, each tagged with its id:\n{$transcripts}";
    }

    /** Write a conversation out as lines, with the tools the agent used. */
    private function transcript(AgentConversation $conversation): string
    {
        $lines = [];

        foreach (Message::query()->current()->where('session_id', $conversation->runtime_session_id)->whereIn('role', [MessageRole::User, MessageRole::Assistant])->oldest()->oldest('id')->get(['role', 'content', 'tool_calls']) as $message) {
            $tools = array_filter(array_map(fn (array $call): string => Cast::string($call['name'] ?? ''), Cast::rows($message->tool_calls ?? [])));
            $lines[] = "{$message->role->value}: ".Str::limit($message->content, self::MAX_MESSAGE_CHARS).($tools === [] ? '' : ' [used: '.implode(', ', $tools).']');
        }

        return implode("\n", $lines);
    }

    /**
     * Keep the proposals enough reviewed conversations support, replacing older pending ones on the same thing.
     *
     * @param  list<array<string, mixed>>  $proposals
     * @param  list<string>  $reviewed
     */
    private function save(Agent $agent, AgentReflectionRun $run, array $proposals, array $reviewed): int
    {
        $skills = $this->skills($agent)->keyBy('slug');
        $saved = 0;

        foreach ($proposals as $proposal) {
            $type = ReflectionType::tryFrom(Cast::string($proposal['type'] ?? ''));
            $evidence = array_values(array_intersect(array_unique(Cast::strings(is_array($proposal['evidence'] ?? null) ? $proposal['evidence'] : [])), $reviewed));
            $skill = $type === ReflectionType::SkillFix ? $skills->get(Cast::string($proposal['skill_slug'] ?? '')) : null;

            if ($type === null || count($evidence) < self::MIN_SUPPORT || ($type === ReflectionType::SkillFix && ! $skill instanceof Skill)) {
                continue;
            }

            AgentReflection::query()->where('agent_id', $agent->id)->where('status', ReflectionStatus::Pending)->where('type', $type)->where('target_skill_id', $skill?->id)
                ->update(['status' => ReflectionStatus::Superseded]);

            $run->reflections()->create([
                'workspace_id' => $agent->workspace_id,
                'agent_id' => $agent->id,
                'type' => $type,
                'title' => Str::limit(Cast::string($proposal['title'] ?? ''), 250),
                'rationale' => Cast::string($proposal['rationale'] ?? ''),
                'proposed_text' => Cast::string($proposal['proposed_text'] ?? ''),
                'target_skill_id' => $skill?->id,
                'evidence' => $evidence,
                'confidence' => max(0, min(100, Cast::int($proposal['confidence'] ?? 0))),
                'support_count' => count($evidence),
            ]);
            $saved++;
        }

        return $saved;
    }

    /**
     * Get the skills on the agent's draft.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Skill>
     */
    private function skills(Agent $agent): \Illuminate\Database\Eloquent\Collection
    {
        return Skill::query()->where('workspace_id', $agent->workspace_id)->whereKey($agent->tools()->where('kind', AgentToolKind::Skill)->pluck('ref'))->get();
    }
}
