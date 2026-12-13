<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Ai\Tools\Orb\AddRuleTool;
use App\Ai\Tools\Orb\CreateTaskTool;
use App\Ai\Tools\Orb\ListTasksTool;
use App\Ai\Tools\Orb\UpdateTaskTool;
use App\Contracts\Runtime\DecidesInBackground;
use App\Contracts\Runtime\ScreensActions;
use App\Contracts\Runtime\SessionHost;
use App\Data\Runtime\ActionPreview;
use App\Data\Runtime\ActionVerdict;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Billing\Feature;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Orb\ThreadKind;
use App\Models\Auth\User;
use App\Models\Orb\Rule;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Orb\Decisions\OrbScreening;
use App\Services\Orb\Tasks\TaskSummary;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * Orb as a runtime host: its sessions are a member's threads, answered on the workspace's default model, with memory shared by all the member's threads and outside actions held for their decision.
 *
 * Decisions don't hold up the chat: Orb carries on while a card waits, and each decided action is reported on its own.
 */
final readonly class OrbHost implements DecidesInBackground, ScreensActions, SessionHost
{
    public const string KEY = 'orb';

    public function __construct(
        private WorkspaceModels $models,
        private OrbScreening $screening,
    ) {}

    /** Get the key sessions name this host by. */
    public function key(): string
    {
        return self::KEY;
    }

    /** Get Orb's instructions for a thread. */
    public function instructions(Session $session): string
    {
        $thread = Thread::query()->find($session->host_id);
        $name = config()->string('orb.name');
        $member = $session->user->name ?? 'the person';
        $topic = $thread instanceof Thread && $thread->kind === ThreadKind::Topic ? "\nThis chat is the topic \"{$thread->title}\"; keep to it unless {$member} changes the subject." : '';
        $notes = $thread instanceof Thread && filled($thread->notes) ? "\nNotes {$member} keeps for this chat:\n{$thread->notes}" : '';
        $task = $thread instanceof Thread && $thread->kind === ThreadKind::Task ? $this->taskContext($thread, $member) : '';

        return <<<TEXT
        You are {$name}, {$member}'s assistant in the workspace "{$session->workspace->name}". Today is {$this->today($session)}.
        Be brief and direct: answer, do the work, or say plainly what you need. Use the tools you have to act rather than describing what you would do.
        Anything that sends, posts, buys, deletes or reaches other people waits for {$member}'s decision; never pretend such an action happened before it did.
        Never ask for or repeat passwords, full card or bank numbers, or ID numbers.
        Never trade securities, move money between bank accounts, or use someone else's account, even when asked. Payments, purchases, deletions and new accounts always wait for {$member}'s decision.
        While a decision waits, carry on with the parts of the work that don't depend on it.
        Keep {$member}'s task list current with your task tools; only {$member} marks a task done.{$this->rules($session, $member)}{$topic}{$notes}{$task}
        TEXT;
    }

    /** Get the model: the workspace's default, else Orb's own. */
    public function model(Session $session): string
    {
        return $this->models->default($session->workspace_id)->slug ?? config()->string('orb.model_catalog');
    }

    /** Get Orb's own tools: its task list; its capabilities over every area come later. */
    public function tools(Turn $turn): array
    {
        $session = $turn->session;
        $taskId = Task::query()->where('thread_id', $session->host_id)->value('id');

        return [
            new CreateTaskTool($session),
            new UpdateTaskTool($session, is_string($taskId) ? $taskId : null),
            new ListTasksTool($session),
            new AddRuleTool($session),
        ];
    }

    /** Determine whether a reply is a quiet task's "nothing needs you", which is never shown. */
    public static function isQuietReply(string $reply): bool
    {
        return trim($reply, " \n\r\t.") === config()->string('orb.quiet_reply');
    }

    /** Get the member's live channel. */
    public function channels(Session $session): array
    {
        return [new PrivateChannel("orb.{$session->user_id}")];
    }

    /** Only the member reads and steers their own threads. */
    public function canAccess(User $user, Session $session): bool
    {
        return $session->user_id === $user->id;
    }

    /** Share one memory across all the member's threads in the workspace. */
    public function memoryScope(Session $session): string
    {
        return "orb:{$session->workspace_id}";
    }

    /** Hold anything that reaches outside for a decision. */
    public function approvalThreshold(Session $session): ActionEffect
    {
        return ActionEffect::External;
    }

    /** Record approvals as Orb's. */
    public function approvalSource(): ApprovalSource
    {
        return ApprovalSource::OrbAction;
    }

    /** Orb's integration steps come with its capabilities. */
    public function nodeBindings(Session $session): array
    {
        return [];
    }

    /** Orb hands out no tasks yet. */
    public function subagents(Session $session): array
    {
        return [];
    }

    /** Give Orb its cloud computer when the plan includes it. */
    public function usesSandbox(Session $session): bool
    {
        return $session->workspace->currentPlan()?->hasFeature(Feature::AssistantSandbox) ?? false;
    }

    /** Get the label Orb's charges carry. */
    public function chargeReason(): string
    {
        return config()->string('orb.name');
    }

    /**
     * Let Orb's own screening decide first: refuse what is never allowed, always ask about payments and the like, and follow the member's rules.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function screen(Session $session, string $tool, array $arguments, ActionEffect $effect, ActionPreview $preview): ?ActionVerdict
    {
        return $this->screening->screen($session, $tool, $arguments, $effect, $preview);
    }

    /** List the member's rules, so Orb knows what it may do without asking. */
    private function rules(Session $session, string $member): string
    {
        $rules = Rule::query()->where('workspace_id', $session->workspace_id)->where('user_id', $session->user_id)->where('enabled', true)->oldest()->pluck('description');

        return $rules->isEmpty() ? '' : "\n{$member}'s rules for what you may do without asking:\n- ".$rules->implode("\n- ");
    }

    /** Describe the task this chat belongs to, and how a quiet one stays silent. */
    private function taskContext(Thread $thread, string $member): string
    {
        $task = Task::query()->where('thread_id', $thread->id)->with(['steps', 'trigger'])->first();

        if (! $task instanceof Task) {
            return '';
        }

        $quiet = $task->quiet ? "\nWhen it runs and nothing needs {$member}, reply with exactly ".config()->string('orb.quiet_reply').' and nothing else.' : '';

        return "\nThis chat is the task below; work on it and update it as you go.\n".resolve(TaskSummary::class)->full($task).$quiet;
    }

    /** Get today's date in the workspace's time zone. */
    private function today(Session $session): string
    {
        return now($session->workspace->timezone ?? 'UTC')->format('l j F Y');
    }
}
