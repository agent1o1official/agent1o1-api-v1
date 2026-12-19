<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

use App\Data\Runtime\NodeBinding;
use App\Data\Runtime\SubagentTarget;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Integrations\ActionEffect;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use Illuminate\Broadcasting\PrivateChannel;
use Laravel\Ai\Contracts\Tool;

/**
 * What owns runtime sessions (an Orb thread, an agent) and shapes how they are answered.
 *
 * The runtime knows nothing of its hosts: each registers itself with
 * SessionHosts, and a session names its host by key.
 */
interface SessionHost
{
    /** Get the key sessions name this host by. */
    public function key(): string;

    /** Get the instructions for a session's turns. */
    public function instructions(Session $session): string;

    /** Get the catalogue model a session's turns run on. */
    public function model(Session $session): string;

    /**
     * Get the host's own tools for a turn.
     *
     * @return list<Tool>
     */
    public function tools(Turn $turn): array;

    /**
     * Get the channels a session's live updates go to.
     *
     * @return list<PrivateChannel>
     */
    public function channels(Session $session): array;

    /** Determine whether a member may read and steer a session. */
    public function canAccess(User $user, Session $session): bool;

    /** Get the memory a session's turns share, as a scope key such as `agent:{id}`, or null for none. */
    public function memoryScope(Session $session): ?string;

    /** Get the least effect a tool call needs approval for, or null when this host's calls never wait. */
    public function approvalThreshold(Session $session): ?ActionEffect;

    /** Get what an approval this host asks for is recorded as coming from. */
    public function approvalSource(): ApprovalSource;

    /**
     * Get the integration steps a session's turns may use as tools.
     *
     * @return list<NodeBinding>
     */
    public function nodeBindings(Session $session): array;

    /**
     * Get who a session may hand tasks to; a sub-agent's own session hands out none.
     *
     * @return list<SubagentTarget>
     */
    public function subagents(Session $session): array;

    /** Determine whether a session's turns may run code on a cloud computer of their own. */
    public function usesSandbox(Session $session): bool;

    /** Get the label a turn's credit charge carries. */
    public function chargeReason(): string;
}
