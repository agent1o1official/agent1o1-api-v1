<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Actions\Triggers\CreateTrigger;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Models\Agents\AgentConversation;
use App\Models\Triggers\Trigger;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Throwable;

/**
 * Follow-ups an agent sets itself: ordinary schedule triggers on the agent that carry on the conversation they were set in, so people see and pause them like any other.
 */
final readonly class AgentFollowUps
{
    private const int MAX_ACTIVE = 20;

    public function __construct(private CreateTrigger $createTrigger) {}

    /** Schedule one, getting what to tell the model. */
    public function schedule(AgentConversation $conversation, string $title, string $task, string $runAt, string $cron): string
    {
        $timezone = $conversation->user?->timezoneIn($conversation->workspace) ?? $conversation->workspace->timezone ?? 'UTC';

        if (trim($task) === '' || ($runAt === '') === ($cron === '')) {
            return 'Say what to do, and give either run_at or cron.';
        }

        if ($runAt !== '') {
            try {
                $slot = CarbonImmutable::parse($runAt, $timezone);
            } catch (Throwable) {
                return 'That isn\'t a date and time I can read. Use one such as 2026-05-04 09:00.';
            }

            if ($slot->isPast()) {
                return "That time has passed: it is {$this->clock($timezone)} for them now.";
            }

            $maxDays = config()->integer('agents.follow_ups.max_days_ahead');

            if ($slot->gt(now()->addDays($maxDays))) {
                return "That is too far ahead: a follow-up can be at most {$maxDays} days away.";
            }
        } elseif (! CronExpression::isValidExpression($cron)) {
            return 'That isn\'t a valid cron expression.';
        } elseif ($this->repeatsTooOften($cron, $timezone)) {
            return 'A repeating follow-up can run at most once every '.config()->integer('agents.follow_ups.min_interval_minutes').' minutes.';
        }

        if ($this->waiting($conversation)->count() >= self::MAX_ACTIVE) {
            return 'Too many follow-ups are waiting already. Cancel one first.';
        }

        try {
            $trigger = $this->createTrigger->handle($conversation->workspace, AgentTriggerTarget::TYPE, $conversation->agent_id, TriggerType::Schedule, ['config' => [
                ...($runAt === '' ? ['cron' => $cron] : ['run_once_at' => CarbonImmutable::parse($runAt, $timezone)->toIso8601String()]),
                'timezone' => $timezone,
                'follow_up' => ['conversation_id' => $conversation->id, 'title' => Str::limit(trim($title) ?: $task, 120, ''), 'task' => Str::limit(trim($task), 2000, ''), 'set_at' => now()->toIso8601String()],
            ]], $conversation->user);
        } catch (PlanLimitExceeded $exception) {
            return "It couldn't be scheduled: {$exception->getMessage()}";
        }

        return "Scheduled; id {$trigger->id}. Next run: ".($trigger->next_run_at?->setTimezone($timezone)->format('l j F Y, H:i') ?? 'none').'.';
    }

    /** List the ones waiting for the same person, for the model. */
    public function describe(AgentConversation $conversation): string
    {
        $timezone = $conversation->workspace->timezone ?? 'UTC';
        $lines = $this->waiting($conversation)->oldest('next_run_at')->get()->map(function (Trigger $trigger) use ($timezone): string {
            $followUp = self::of($trigger) ?? ['title' => '', 'task' => ''];
            $repeats = is_string($trigger->config['cron'] ?? null) ? ", repeats: {$trigger->config['cron']}" : '';

            return "- [{$trigger->id}] {$followUp['title']}: {$followUp['task']} (next: ".($trigger->next_run_at?->setTimezone($timezone)->format('j M Y, H:i') ?? 'none').$repeats.')';
        });

        return $lines->isEmpty() ? 'No follow-ups are waiting.' : $lines->implode("\n");
    }

    /** Switch one off, keeping its history; false when the person has no such follow-up waiting. */
    public function cancel(AgentConversation $conversation, string $id): bool
    {
        $trigger = Str::isUuid($id) ? $this->waiting($conversation)->whereKey($id)->first() : null;

        return $trigger instanceof Trigger && $trigger->update(['is_active' => false]);
    }

    /**
     * Read the follow-up a trigger carries, or null for an ordinary trigger.
     *
     * @return ?array{conversation_id: string, title: string, task: string, set_at: string}
     */
    public static function of(Trigger $trigger): ?array
    {
        $followUp = $trigger->config['follow_up'] ?? null;

        return ! is_array($followUp) || ! is_string($followUp['conversation_id'] ?? null) ? null : [
            'conversation_id' => $followUp['conversation_id'],
            'title' => is_string($followUp['title'] ?? null) ? $followUp['title'] : '',
            'task' => is_string($followUp['task'] ?? null) ? $followUp['task'] : '',
            'set_at' => is_string($followUp['set_at'] ?? null) ? $followUp['set_at'] : '',
        ];
    }

    /**
     * Get the follow-ups waiting for the same person with the same agent.
     *
     * @return Builder<Trigger>
     */
    private function waiting(AgentConversation $conversation): Builder
    {
        return Trigger::query()->where('workspace_id', $conversation->workspace_id)->where('target_type', AgentTriggerTarget::TYPE)->where('target_id', $conversation->agent_id)
            ->where('is_active', true)->whereNotNull('config->follow_up->conversation_id')
            ->when($conversation->user_id === null, fn (Builder $query): Builder => $query->whereNull('created_by'), fn (Builder $query): Builder => $query->where('created_by', $conversation->user_id));
    }

    /**
     * Determine if a cron runs more often than the minimum, checked over its next few runs so a burst inside one hour can't slip through.
     */
    private function repeatsTooOften(string $cron, string $timezone): bool
    {
        $minimum = config()->integer('agents.follow_ups.min_interval_minutes');
        $runs = new CronExpression($cron)->getMultipleRunDates(6, now(), timeZone: $timezone);

        for ($index = 1, $count = count($runs); $index < $count; $index++) {
            if (($runs[$index]->getTimestamp() - $runs[$index - 1]->getTimestamp()) / 60 < $minimum) {
                return true;
            }
        }

        return false;
    }

    /** Say what time it is somewhere. */
    private function clock(string $timezone): string
    {
        return now($timezone)->format('Y-m-d H:i');
    }
}
