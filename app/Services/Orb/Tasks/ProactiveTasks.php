<?php

declare(strict_types=1);

namespace App\Services\Orb\Tasks;

use App\Actions\Orb\CreateTask;
use App\Actions\Orb\RunTask;
use App\Actions\Orb\UpdateTask;
use App\Data\Orb\NewTask;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\TaskPreset;
use App\Enums\Orb\TaskStatus;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Exceptions\Orb\TaskChangeRefused;
use App\Exceptions\Workspaces\WorkspaceSuspended;
use App\Models\Auth\User;
use App\Models\Orb\OrbSettings;
use App\Models\Orb\Task;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Orb\Delivery;
use App\Services\Orb\Threads;

/** The work Orb starts by itself: the morning brief and check-ins, set up once when a member first connects their email or calendar, and switched on or off from then on. */
final readonly class ProactiveTasks
{
    /** @var array<string, TaskPreset> */
    public const array SWITCHES = ['brief' => TaskPreset::Brief, 'check_ins' => TaskPreset::CheckIn];

    private const string FIRST_BRIEF = <<<'TEXT'
        This is my first brief: I have just connected my account and want to see what you can do. Write it now, whatever the time or day, from what is already in my apps: the last few days of messages and the next few days of my calendar.
        End with the three most useful things you could do for me right now, each about something real you found, and add each as a suggested task I can accept. Suggest fewer when there aren't three, and never make one up.
        TEXT;

    public function __construct(
        private CreateTask $create,
        private UpdateTask $update,
        private Threads $threads,
        private Delivery $delivery,
        private RunTask $run,
        private CreditGate $credits,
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
        $brief = null;

        try {
            foreach ($missing as $preset) {
                $task = $this->create->handle(new NewTask($user, $workspace, preset: $preset));
                $brief = $preset === TaskPreset::Brief ? $task : $brief;
                $made++;
            }
        } catch (PlanLimitExceeded|TaskChangeRefused) {
            // This runs inside the account connection, which a full plan must not fail.
        }

        if ($made === 0) {
            OrbSettings::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->update(['proactive_started_at' => null]);

            return;
        }

        $startsNow = $brief instanceof Task && $this->canStartNow($workspace, $user);
        $opening = $startsNow
            ? 'I\'m writing your first brief now, with things I can do for you today. After that I\'ll send you a short one each working day at 8'
            : 'From the next working day I\'ll send you a short brief each morning at 8';

        $thread = $this->threads->main($workspace->id, $user->id);
        $message = $thread->messages()->create([
            'role' => MessageRole::Orb,
            'content' => "You're connected. {$opening}".($made === count($missing)
                ? ', and look through your apps every few hours, writing only when something needs you. This uses your credits. You can change the times or switch either one off in settings, or just tell me.'
                : '. This uses your credits. Your plan has no room for the check-ins as well. You can change the time or switch the brief off in settings, or just tell me.'),
            'source' => 'orb',
        ]);
        $thread->forceFill(['last_message_at' => now()])->save();
        $this->delivery->send($message);

        if ($startsNow) {
            // This runs inside the account connection, which a brief that can't start must not fail.
            rescue(fn (): Run => $this->run->handle($brief->loadMissing('thread.runtimeSession'), TriggerType::Manual->value, [], self::FIRST_BRIEF));
        }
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

    /** Determine whether the first brief can be written now: the member hasn't paused their scheduled tasks, and the workspace has credits. */
    private function canStartNow(Workspace $workspace, User $user): bool
    {
        if (OrbSettings::schedulesPaused($workspace->id, $user->id)) {
            return false;
        }

        try {
            $this->credits->assertCanSpend($workspace, countHolds: false);
        } catch (InsufficientCredits|WorkspaceSuspended) {
            return false;
        }

        return true;
    }

    /** Find the member's task of a kind, the one that is on first. */
    private function find(Workspace $workspace, User $user, TaskPreset $preset): ?Task
    {
        return Task::query()->with('trigger')->where('workspace_id', $workspace->id)->where('user_id', $user->id)->where('preset', $preset)->get()
            ->sortByDesc(fn (Task $task): bool => $task->isActive())->first();
    }
}
