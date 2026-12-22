<?php

declare(strict_types=1);

namespace App\Actions\Triggers;

use App\Enums\Billing\PlanLimit;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Models\Triggers\Trigger;
use App\Services\Billing\PlanLimits;

/** Change a trigger's settings, on/off state, account or signing secret. */
final readonly class UpdateTrigger
{
    public function __construct(private PlanLimits $limits) {}

    /**
     * Update it; switching it back on clears both streaks so one failure can't trip it again, and an empty secret removes it.
     *
     * @param  array{config?: ?array<string, mixed>, is_active?: ?bool, credential_id?: ?string, signing_secret?: ?string}  $data
     *
     * @throws PlanLimitExceeded
     */
    public function handle(Trigger $trigger, array $data): Trigger
    {
        // A one-time run switched itself off when it fired; a new time switches it back on.
        $rescheduled = ! array_key_exists('is_active', $data) && $trigger->type === TriggerType::Schedule && $trigger->disabled_reason === null && $trigger->isRescheduledBy($data['config'] ?? []);
        $reactivating = (($data['is_active'] ?? false) === true || $rescheduled) && ! $trigger->is_active;

        if ($reactivating) {
            $this->limits->assertCanCreate($trigger->workspace, PlanLimit::ActiveTriggers);
        }

        $trigger->fill([
            'config' => array_key_exists('config', $data) ? $data['config'] ?? [] : $trigger->config,
            'is_active' => $data['is_active'] ?? ($reactivating ? true : $trigger->is_active),
        ]);

        if ($reactivating) {
            $trigger->forceFill(['consecutive_failure_count' => 0, 'consecutive_skip_count' => 0, 'disabled_reason' => null]);
        }

        if (array_key_exists('credential_id', $data) && $trigger->type->usesCredential()) {
            $trigger->credential_id = $data['credential_id'];
        }

        if (array_key_exists('signing_secret', $data)) {
            $trigger->signing_secret = ($data['signing_secret'] ?? '') === '' ? null : $data['signing_secret'];
        }

        $trigger->save();

        return $trigger;
    }
}
