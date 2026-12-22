<?php

declare(strict_types=1);

namespace App\Http\Resources\Triggers;

use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Triggers\TriggerStatus;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a trigger: what it starts, how it fires, and how it is doing.
 *
 * @mixin Trigger
 */
final class TriggerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Trigger $trigger */
        $trigger = $this->resource;
        $workspace = $request->route('workspace');
        $user = $request->user();
        // Anyone holding a webhook's URL can start it, so only those who manage triggers see it.
        $manages = $workspace instanceof Workspace && $user instanceof User && $workspace->allows($user, Permission::TriggerManage);

        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'target_name' => resolve(TriggerTargets::class)->name($trigger),
            'trigger_node_key' => $this->trigger_node_key,
            'type' => $this->type->value,
            'preset' => $this->preset_key,
            'config' => $this->config,
            'token' => $this->when($manages && $this->type->usesToken(), $this->token),
            'webhook_url' => $this->when($manages && $this->type->usesToken() && $this->token !== null, fn (): string => route('hooks.trigger', ['token' => $this->token])),
            'has_signing_secret' => $this->signing_secret !== null && $this->signing_secret !== '',
            'credential_id' => $this->credential_id,
            'is_active' => $this->is_active,
            'disabled_reason' => $this->disabled_reason?->value,
            'consecutive_failure_count' => $this->consecutive_failure_count,
            'consecutive_skip_count' => $this->consecutive_skip_count,
            'max_failures' => $this->maxFailures(),
            'last_run_at' => $this->last_run_at,
            'next_run_at' => $this->next_run_at,
            'next_poll_at' => $this->next_poll_at,
            'status' => resolve(TriggerStatus::class)->for($trigger),
            'last_event_at' => $this->when(array_key_exists('last_event_at', $trigger->getAttributes()), fn (): mixed => $trigger->getAttribute('last_event_at')),
            'stats_24h' => $this->when(array_key_exists('fired_24h_count', $trigger->getAttributes()), fn (): array => [
                'fired' => Cast::int($trigger->getAttribute('fired_24h_count')),
                'failed' => Cast::int($trigger->getAttribute('failed_24h_count')),
                'skipped' => Cast::int($trigger->getAttribute('skipped_24h_count')),
                'rejected' => Cast::int($trigger->getAttribute('rejected_24h_count')),
            ]),
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
