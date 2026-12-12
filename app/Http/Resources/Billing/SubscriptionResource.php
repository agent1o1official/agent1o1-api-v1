<?php

declare(strict_types=1);

namespace App\Http\Resources\Billing;

use App\Models\Billing\Subscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Subscription */
final class SubscriptionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'gateway' => $this->gateway->value,
            'status' => $this->status->value,
            'interval' => $this->interval?->value,
            'trial_ends_at' => $this->trial_ends_at,
            'ends_at' => $this->ends_at,
            'current_period_starts_at' => $this->current_period_starts_at,
            'current_period_ends_at' => $this->current_period_ends_at,
            'on_grace_period' => $this->onGracePeriod(),
            'plan' => PlanResource::make($this->whenLoaded('plan')),
        ];
    }
}
