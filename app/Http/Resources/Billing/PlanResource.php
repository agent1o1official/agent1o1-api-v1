<?php

declare(strict_types=1);

namespace App\Http\Resources\Billing;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Models\Billing\Plan;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a plan; buy options come from available_intervals, which counts only gateways taking payments now.
 *
 * @mixin Plan
 */
final class PlanResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $available = resolve(PaymentManager::class)->available();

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
            'offered_intervals' => $this->values($this->offeredIntervals()),
            'available_intervals' => $this->values(array_values(array_filter(
                BillingInterval::cases(),
                fn (BillingInterval $interval): bool => array_any($available, fn (PaymentGateway $gateway): bool => $this->isSoldOn($interval, $gateway)),
            ))),
            'gateway_intervals' => array_combine(
                array_map(fn (PaymentGateway $gateway): string => $gateway->value, $available),
                array_map(fn (PaymentGateway $gateway): array => $this->values(array_values(array_filter(
                    BillingInterval::cases(),
                    fn (BillingInterval $interval): bool => $this->isSoldOn($interval, $gateway),
                ))), $available),
            ),
        ];
    }

    /**
     * Get the values of some intervals.
     *
     * @param  list<BillingInterval>  $intervals
     *
     * @return list<string>
     */
    private function values(array $intervals): array
    {
        return array_map(fn (BillingInterval $interval): string => $interval->value, $intervals);
    }
}
