<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Actions\Agents\HandOff;
use App\Actions\Approvals\CloseApprovals;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Approvals\ApprovalStatus;
use App\Models\Agents\AgentConversation;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Orb\Inbox;
use App\Models\Orb\MessageFeedback;
use App\Models\Orb\OrbSettings;
use App\Models\Orb\ReplyWatch;
use App\Models\Orb\Rule;
use App\Models\Orb\StyleRevision;
use App\Models\Orb\Task;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Tasks\TaskSchedules;
use Illuminate\Support\Facades\DB;

/**
 * Delete everything Orb holds about a member in a workspace: chats, tasks and their schedules, rules, memory, style, mailbox settings, reminders and choices.
 *
 * Decisions still waiting are withdrawn, and customers handed to the member go back to their agent first. Saved work, knowledge and connected apps stay.
 */
final readonly class DeleteOrbData
{
    public function __construct(
        private DeleteChatHistory $chats,
        private ResetMemory $memory,
        private CloseApprovals $approvals,
        private HandOff $handOff,
    ) {}

    /**
     * Delete it, getting how much of each went.
     *
     * @return array<string, int>
     */
    public function handle(Workspace $workspace, User $user): array
    {
        $this->approvals->handle(Approval::query()->where('workspace_id', $workspace->id)->where('source', ApprovalSource::OrbAction)->whereJsonContains('approver_ids', $user->id), ApprovalStatus::Withdrawn, 'Orb\'s data was deleted.');
        $tasks = Task::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->pluck('id');

        foreach (AgentConversation::query()->whereIn('handoff_task_id', $tasks)->whereNotNull('handed_off_at')->get() as $conversation) {
            $this->handOff->handBack($conversation);
        }

        return DB::transaction(function () use ($workspace, $user, $tasks): array {
            $own = ['workspace_id' => $workspace->id, 'user_id' => $user->id];
            Trigger::query()->where('workspace_id', $workspace->id)->where('target_type', TaskSchedules::TARGET)->whereIn('target_id', $tasks)->get()->each->delete();
            MessageFeedback::query()->where($own)->delete();
            $deleted = [
                'chats' => $this->chats->handle($workspace, $user),
                'tasks' => Cast::int(Task::query()->whereKey($tasks)->delete()),
                'rules' => Cast::int(Rule::query()->where($own)->delete()),
                'memories' => $this->memory->handle($workspace, $user),
            ];
            StyleRevision::query()->where($own)->delete();
            ReplyWatch::query()->where($own)->delete();
            Inbox::query()->where($own)->get()->each->delete();
            OrbSettings::query()->where($own)->delete();

            return $deleted;
        });
    }
}
