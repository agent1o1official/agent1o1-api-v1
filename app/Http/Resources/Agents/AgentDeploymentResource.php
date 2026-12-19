<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Agents\AgentDeployment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An agent deployed on a channel account, with this month's spend.
 *
 * @mixin AgentDeployment
 */
final class AgentDeploymentResource extends JsonResource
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
            'id' => $this->id,
            'agent_id' => $this->agent_id,
            'channel_account_id' => $this->channel_account_id,
            'places' => $this->places ?? [],
            'is_default' => $this->isDefault(),
            'channel' => $this->whenLoaded('channelAccount', fn (): array => ['kind' => $this->channelAccount->kind->value, 'name' => $this->channelAccount->name]),
            'status' => $this->status->value,
            'monthly_credit_limit' => $this->monthly_credit_limit,
            'effective_monthly_credit_limit' => $this->creditLimit(),
            'credits_this_month' => $this->creditsThisMonth(),
            'idle_minutes' => $this->idle_minutes,
            'fallback_message' => $this->fallback_message,
            'created_at' => $this->created_at,
        ];
    }
}
