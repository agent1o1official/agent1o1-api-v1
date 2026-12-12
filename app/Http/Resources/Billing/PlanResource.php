<?php

declare(strict_types=1);

namespace App\Http\Resources\Billing;

use App\Enums\Billing\BillingInterval;
use App\Models\Billing\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Plan */
final class PlanResource extends JsonResource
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
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'tier' => $this->tier,
            'price_monthly' => $this->price_monthly,
            'price_quarterly' => $this->price_quarterly,
            'price_yearly' => $this->price_yearly,
            'price_lifetime' => $this->price_lifetime,
            'credits_monthly' => $this->credits_monthly,
            'limits' => $this->limits,
            'features' => $this->features,
            'trial_days' => $this->trial_days,
            'badge' => $this->badge,
            'is_active' => $this->is_active,
            'offered_intervals' => array_map(fn (BillingInterval $interval): string => $interval->value, $this->offeredIntervals()),
        ];
    }
}
