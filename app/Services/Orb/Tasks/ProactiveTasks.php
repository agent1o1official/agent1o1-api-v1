<?php

declare(strict_types=1);

namespace App\Services\Orb\Tasks;

use App\Actions\Orb\CreateTask;
use App\Actions\Orb\UpdateTask;
use App\Data\Orb\NewTask;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\TaskPreset;
use App\Enums\Orb\TaskStatus;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Exceptions\Orb\TaskChangeRefused;
use App\Models\Auth\User;
use App\Models\Orb\OrbSettings;
use App\Models\Orb\Task;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Delivery;
use App\Services\Orb\Threads;

/** The work Orb starts by itself: the morning brief and check-ins, set up once when a member first connects their email or calendar, and switched on or off from then on. */
final readonly class ProactiveTasks
{
    /** @var array<string, TaskPreset> */
    public const array SWITCHES = ['brief' => TaskPreset::Brief, 'check_ins' => TaskPreset::CheckIn];

    public function __construct(
        private CreateTask $create,
        private UpdateTask $update,
        private Threads $threads,
        private Delivery $delivery,
    ) {}

    /** Set them up the first time and say so; a member who already has them, or switched them off, is left alone. */
    public function setUp(Workspace $workspace, User $user): void
    {
        OrbSettings::query()->firstOrCreate(['workspace_id' => $workspace->id, 'user_id' => $user->id]);

        if (OrbSettings::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->whereNull('proactive_started_at')->update(['proactive_started_at' => now()]) !== 1) {
            return;
        }

        $missing = array_filter(self::SWITCHES, fn (TaskPreset $preset): bool => ! $this->find($workspace, $user, $preset) instanceof Task);

        if ($missing === []) {
            return;
        }

        $made = 0;

        try {
            foreach ($missing as $preset) {
                $this->create->handle(new NewTask($user, $workspace, preset: $preset));
                $made++;
            }
        } catch (PlanLimitExceeded|TaskChangeRefused) {
            // This runs inside the account connection, which a full plan must not fail.
        }

        if ($made === 0) {
            OrbSettings::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->update(['proactive_started_at' => null]);

            return;
        }

        $thread = $this->threads->main($workspace->id, $user->id);
        $message = $thread->messages()->create([
            'role' => MessageRole::Orb,
            'content' => $made === count($missing)
                ? 'You\'re connected. From the next working day I\'ll send you a short brief each morning at 8, and look through your apps every few hours, writing only when something needs you. This uses your credits. You can change the times or switch either one off in settings, or just tell me.'
                : 'You\'re connected. From the next working day I\'ll send you a short brief each morning at 8. This uses your credits. Your plan has no room for the check-ins as well. You can change the time or switch the brief off in settings, or just tell me.',
            'source' => 'orb',
        ]);
        $thread->forceFill(['last_message_at' => now()])->save();
        $this->delivery->send($message);
    }

    /**
     * Get which are on.
     *
     * @return array<string, bool>
     */
    public function state(Workspace $workspace, User $user): array
    {
        return array_map(fn (TaskPreset $preset): bool => $this->find($workspace, $user, $preset)?->isActive() ?? false, self::SWITCHES);
    }

    /** Switch one on or off; off keeps it saved, with whatever the member changed in it. */
    public function switch(Workspace $workspace, User $user, TaskPreset $preset, bool $on): void
    {
        $task = $this->find($workspace, $user, $preset);

        if ($task instanceof Task) {
            $this->update->handle($task, ['status' => $on ? TaskStatus::Active : TaskStatus::Saved], byMember: true);
        } elseif ($on) {
            $this->create->handle(new NewTask($user, $workspace, preset: $preset));
        }
    }

    /** Find the member's task of a kind, the one that is on first. */
    private function find(Workspace $workspace, User $user, TaskPreset $preset): ?Task
    {
        return Task::query()->with('trigger')->where('workspace_id', $workspace->id)->where('user_id', $user->id)->where('preset', $preset)->get()
            ->sortByDesc(fn (Task $task): bool => $task->isActive())->first();
    }
}
