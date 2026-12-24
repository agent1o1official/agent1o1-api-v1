<?php

declare(strict_types=1);

namespace App\Actions\Triggers;

use App\Enums\Billing\PlanLimit;
use App\Enums\Triggers\TriggerType;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Models\Auth\User;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\PlanLimits;

/** Create a trigger through the API; a webhook gets its URL token. */
final readonly class CreateTrigger
{
    public function __construct(private PlanLimits $limits) {}

    /**
     * Create it, within the plan's active triggers when it starts on.
     *
     * @param  array{preset?: ?string, config?: ?array<string, mixed>, is_active?: ?bool, credential_id?: ?string, signing_secret?: ?string}  $data
     *
     * @throws PlanLimitExceeded
     */
    public function handle(Workspace $workspace, string $targetType, string $targetId, TriggerType $type, array $data, ?User $createdBy = null): Trigger
    {
        $active = $data['is_active'] ?? true;

        if ($active) {
            $this->limits->assertCanCreate($workspace, PlanLimit::ActiveTriggers);
        }

        $trigger = new Trigger([
            'workspace_id' => $workspace->id,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'type' => $type,
            'preset_key' => $data['preset'] ?? null,
            'config' => $data['config'] ?? [],
            'is_active' => $active,
            'credential_id' => $type->usesCredential() ? $data['credential_id'] ?? null : null,
            'created_by' => $createdBy?->id,
        ]);

        $trigger->forceFill([
            'token' => $type->usesToken() ? Trigger::generateToken() : null,
            'signing_secret' => ($data['signing_secret'] ?? '') === '' ? null : $data['signing_secret'],
        ])->save();

        return $trigger;
    }
}
