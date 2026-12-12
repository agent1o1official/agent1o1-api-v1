<?php

declare(strict_types=1);

namespace App\Services\Triggers;

use App\Enums\Triggers\TriggerDisabledReason;
use App\Enums\Triggers\TriggerType;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Triggers\Trigger;
use Illuminate\Support\Facades\Date;

/**
 * Say how a trigger gets its events and whether it is working, in a few states that each come with one thing to do.
 *
 * @phpstan-type TriggerStatusShape array{delivery: array{mode: string, label: string}, state: string, label: string, hint: ?string, action: ?string, last_event_at: ?string, next_check_at: ?string}
 */
final readonly class TriggerStatus
{
    /**
     * Describe the trigger.
     *
     * @return TriggerStatusShape
     */
    public function for(Trigger $trigger): array
    {
        [$state, $label, $hint, $action] = $this->describe($trigger);
        $lastEvent = array_key_exists('last_event_at', $trigger->getAttributes()) ? $trigger->getAttributes()['last_event_at'] : $trigger->events()->max('created_at');
        $nextCheck = $trigger->is_active ? match ($trigger->type) {
            TriggerType::Schedule => $trigger->next_run_at,
            TriggerType::Polling => $trigger->next_poll_at,
            default => null,
        } : null;

        return [
            'delivery' => $this->delivery($trigger),
            'state' => $state,
            'label' => $label,
            'hint' => $hint,
            'action' => $action,
            'last_event_at' => is_string($lastEvent) ? Date::parse($lastEvent)->toIso8601String() : null,
            'next_check_at' => $nextCheck?->toIso8601String(),
        ];
    }

    /**
     * Get the state, its label, a hint and the one action that fixes it.
     *
     * @return array{0: string, 1: string, 2: ?string, 3: ?string}
     */
    private function describe(Trigger $trigger): array
    {
        if ($trigger->workspace->isSuspended()) {
            return ['suspended', 'Workspace suspended', 'Nothing runs while the workspace is suspended.', null];
        }

        if (! $trigger->is_active) {
            return match ($trigger->disabled_reason) {
                TriggerDisabledReason::Storm => ['off_storm', 'Off: too many events', "More than {$trigger->stormLimit()} events arrived in a minute. Check the source, then switch it back on.", 'resume'],
                TriggerDisabledReason::Failures => ['off_failures', 'Off after failures', 'It failed too many times in a row. Fix the cause, then switch it back on.', 'resume'],
                TriggerDisabledReason::Skips => ['off_skips', 'Off: runs were dropped', 'Too many events were dropped (no credits, or the last run was still going). Switch it back on when ready.', 'resume'],
                null => ['paused', 'Paused', null, 'resume'],
            };
        }

        return match ($trigger->type) {
            TriggerType::Polling => $this->accountNeedsReconnecting($trigger)
                ? ['reconnect_needed', 'Reconnect account', 'The connected account has expired or been revoked.', 'reconnect']
                : ['checking', 'Checking for new items', null, null],
            TriggerType::Schedule => ['scheduled', 'Scheduled', null, null],
            TriggerType::Webhook => ['listening', 'Listening', null, null],
            TriggerType::Manual => ['manual', 'Run by hand', null, null],
        };
    }

    /**
     * Get how events reach it.
     *
     * @return array{mode: string, label: string}
     */
    private function delivery(Trigger $trigger): array
    {
        return match ($trigger->type) {
            TriggerType::Webhook => ['mode' => 'webhook', 'label' => 'On request'],
            TriggerType::Schedule => ['mode' => 'schedule', 'label' => 'On a schedule'],
            TriggerType::Manual => ['mode' => 'manual', 'label' => 'Run by hand'],
            TriggerType::Polling => ['mode' => 'polling', 'label' => 'Checks every '.$this->minutes($trigger->pollIntervalMinutes())],
        };
    }

    /** Word a number of minutes: "5 min", "1 hour". */
    private function minutes(int $minutes): string
    {
        return $minutes >= 60 && $minutes % 60 === 0 ? ($minutes / 60).' hour'.($minutes > 60 ? 's' : '') : "{$minutes} min";
    }

    /** Determine whether the trigger's account had its refresh rejected. */
    private function accountNeedsReconnecting(Trigger $trigger): bool
    {
        if ($trigger->credential_id === null) {
            return false;
        }

        $credential = ConnectorCredential::query()->find($trigger->credential_id);

        return $credential !== null && isset($credential->data['refresh_rejected_at']);
    }
}
