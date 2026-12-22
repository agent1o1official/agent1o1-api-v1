<?php

declare(strict_types=1);

namespace App\Services\Triggers;

use App\Contracts\Integrations\NeedsPushDelivery;
use App\Enums\Triggers\SubscriptionStatus;
use App\Enums\Triggers\TriggerDisabledReason;
use App\Enums\Triggers\TriggerType;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Triggers\Trigger;
use App\Services\Integrations\Registry\NodeRegistry;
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
                TriggerDisabledReason::Trashed => ['off_trashed', 'Off: in the trash', 'Its Playbook is in the trash. Restore the Playbook to switch it back on.', null],
                TriggerDisabledReason::AccountReclaimed => ['off_reclaimed', 'Off: account review', 'The account that owns this workspace was claimed by its email owner. Check what this trigger does, then switch it back on.', 'resume'],
                null => ['paused', 'Paused', null, 'resume'],
            };
        }

        return match ($trigger->type) {
            TriggerType::Polling => $this->polling($trigger),
            TriggerType::Schedule => ['scheduled', 'Scheduled', null, null],
            TriggerType::Webhook => ['listening', 'Listening', null, null],
            TriggerType::Manual => ['manual', 'Run by hand', null, null],
        };
    }

    /**
     * Describe a polling trigger, with its instant delivery.
     *
     * @return array{0: string, 1: string, 2: ?string, 3: ?string}
     */
    private function polling(Trigger $trigger): array
    {
        if ($this->accountNeedsReconnecting($trigger)) {
            return ['reconnect_needed', 'Reconnect account', 'The connected account has expired or been revoked.', 'reconnect'];
        }

        $subscription = $trigger->subscription;

        if ($subscription?->status !== SubscriptionStatus::Active && $this->needsPush($trigger)) {
            return ['needs_push', 'Needs instant delivery', 'This trigger only works with instant delivery, which is off or not working, so nothing will start it.', null];
        }

        return match ($subscription?->status) {
            null => ['checking', 'Checking for new items', null, null],
            SubscriptionStatus::Active => ['listening', 'Listening', $subscription->last_error, null],
            SubscriptionStatus::Pending => ['connecting', 'Connecting', 'Instant delivery is being set up. It keeps checking meanwhile.', null],
            SubscriptionStatus::Degraded => ['degraded', 'Using fallback checks', $subscription->last_error ?? 'Instant delivery is not working right now, so it checks on a timer instead.', null],
            SubscriptionStatus::ReconnectNeeded => ['reconnect_needed', 'Reconnect account', $subscription->last_error ?? 'Reconnect the account to get instant delivery.', 'reconnect'],
            SubscriptionStatus::Failed => ['checking', 'Checking for new items', $subscription->last_error ?? 'Instant delivery is not available for this trigger.', null],
        };
    }

    /** Determine whether the trigger's event can only be heard as it happens, never found by looking. */
    private function needsPush(Trigger $trigger): bool
    {
        $type = $trigger->config['node_type'] ?? null;
        $nodes = resolve(NodeRegistry::class);

        return is_string($type) && $nodes->has($type) && $nodes->resolve($type) instanceof NeedsPushDelivery;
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
            TriggerType::Polling => $trigger->hasWorkingPush() ? ['mode' => 'instant', 'label' => 'Instant'] : ['mode' => 'polling', 'label' => 'Checks every '.$this->minutes($trigger->pollIntervalMinutes())],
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
