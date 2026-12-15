<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Agents\AgentPolicy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A workspace's limits on all its agents.
 *
 * @mixin AgentPolicy
 */
final class AgentPolicyResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'max_autonomy' => $this->max_autonomy?->value,
            'allow_destructive_on_autopilot' => $this->allow_destructive_on_autopilot,
            'guardrails' => $this->guardrails ?? [],
            'approval_expires_minutes' => $this->approval_expires_minutes,
            'updated_at' => $this->updated_at,
        ];
    }
}
