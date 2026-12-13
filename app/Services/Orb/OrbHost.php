<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Contracts\Runtime\SessionHost;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Billing\Feature;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Orb\ThreadKind;
use App\Models\Auth\User;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Ai\Catalog\WorkspaceModels;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * Orb as a runtime host: its sessions are a member's threads, answered on the workspace's default model, with memory shared by all the member's threads and outside actions held for their decision.
 */
final readonly class OrbHost implements SessionHost
{
    public const string KEY = 'orb';

    public function __construct(private WorkspaceModels $models) {}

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

        return <<<TEXT
        You are {$name}, {$member}'s assistant in the workspace "{$session->workspace->name}". Today is {$this->today($session)}.
        Be brief and direct: answer, do the work, or say plainly what you need. Use the tools you have to act rather than describing what you would do.
        Anything that sends, posts, buys, deletes or reaches other people waits for {$member}'s decision; never pretend such an action happened before it did.
        Never ask for or repeat passwords, full card or bank numbers, or ID numbers.{$topic}{$notes}
        TEXT;
    }

    /** Get the model: the workspace's default, else Orb's own. */
    public function model(Session $session): string
    {
        return $this->models->default($session->workspace_id)->slug ?? config()->string('orb.model_catalog');
    }

    /** Get Orb's own tools; its capabilities over every area come later. */
    public function tools(Turn $turn): array
    {
        return [];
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

    /** Get today's date in the workspace's time zone. */
    private function today(Session $session): string
    {
        return now($session->workspace->timezone ?? 'UTC')->format('l j F Y');
    }
}
