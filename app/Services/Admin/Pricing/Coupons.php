<?php

declare(strict_types=1);

namespace App\Services\Admin\Pricing;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Billing\Plan;
use App\Models\Billing\PricingCoupon;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;
use Throwable;

/**
 * Discount codes, mirrored into Stripe as a coupon plus the promotion code customers type at Checkout.
 *
 * Stripe is written first, so a rejection (a code already taken, say) leaves
 * nothing behind; if the local write then fails, the code is switched off
 * again. Stripe coupons can't be edited, so afterwards a code can only be
 * switched on or off.
 */
final readonly class Coupons
{
    public function __construct(private StripeClient $stripe, private AdminAudit $audit) {}

    /**
     * Create a code.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AdminRefused
     */
    public function create(SuperAdmin $actor, array $data, string $reason): PricingCoupon
    {
        $planIds = Cast::strings($data['plan_ids'] ?? []);
        $expiresAt = isset($data['expires_at']) ? now()->parse(Cast::string($data['expires_at'])) : null;

        try {
            $couponParams = ['name' => Cast::string($data['name']), 'duration' => Cast::string($data['duration'])];

            if (isset($data['percent_off'])) {
                $couponParams['percent_off'] = Cast::float($data['percent_off']);
            } else {
                $couponParams['amount_off'] = Cast::int($data['amount_off'] ?? 0);
                $couponParams['currency'] = strtolower(Cast::string($data['currency'] ?? config('payments.currency', 'usd')));
            }

            if (isset($data['duration_in_months'])) {
                $couponParams['duration_in_months'] = Cast::int($data['duration_in_months']);
            }

            if ($planIds !== []) {
                $couponParams['applies_to'] = ['products' => $this->products($planIds)];
            }

            $coupon = $this->stripe->coupons->create($couponParams);
            $promotionParams = ['promotion' => ['type' => 'coupon', 'coupon' => $coupon->id], 'code' => Cast::string($data['code'])];

            if (isset($data['max_redemptions'])) {
                $promotionParams['max_redemptions'] = Cast::int($data['max_redemptions']);
            }

            if ($expiresAt instanceof CarbonInterface) {
                $promotionParams['expires_at'] = $expiresAt->getTimestamp();
            }

            $promotion = $this->stripe->promotionCodes->create($promotionParams);
        } catch (ApiErrorException $e) {
            throw new AdminRefused('Stripe rejected the code: '.$e->getMessage(), 422);
        }

        try {
            $local = PricingCoupon::query()->create([...array_intersect_key($data, array_flip(['code', 'name', 'percent_off', 'amount_off', 'currency', 'duration', 'duration_in_months', 'max_redemptions'])), 'expires_at' => $expiresAt, 'plan_ids' => $planIds === [] ? null : $planIds, 'stripe_coupon_id' => $coupon->id, 'stripe_promotion_code_id' => $promotion->id, 'created_by' => $actor->id]);
        } catch (Throwable $e) {
            $this->stripe->promotionCodes->update($promotion->id, ['active' => false]);

            throw $e;
        }

        $this->audit->record($actor, 'pricing.coupon.created', $local, null, $local->only(['code', 'percent_off', 'amount_off', 'duration', 'plan_ids']), $reason);

        return $local;
    }

    /**
     * Switch a code on or off.
     *
     * @throws AdminRefused
     */
    public function setActive(SuperAdmin $actor, PricingCoupon $coupon, bool $active, string $reason): PricingCoupon
    {
        try {
            if ($coupon->stripe_promotion_code_id !== null) {
                $this->stripe->promotionCodes->update($coupon->stripe_promotion_code_id, ['active' => $active]);
            }
        } catch (ApiErrorException $e) {
            throw new AdminRefused('Stripe refused: '.$e->getMessage(), 422);
        }

        $coupon->update(['is_active' => $active]);
        $this->audit->record($actor, $active ? 'pricing.coupon.activated' : 'pricing.coupon.deactivated', $coupon, ['is_active' => ! $active], ['is_active' => $active], $reason);

        return $coupon;
    }

    /** Pull how many times the code has been used from Stripe, keeping the last known count when Stripe can't be reached. */
    public function refreshRedemptions(PricingCoupon $coupon): PricingCoupon
    {
        if ($coupon->stripe_promotion_code_id === null) {
            return $coupon;
        }

        try {
            $coupon->update(['times_redeemed' => Cast::int($this->stripe->promotionCodes->retrieve($coupon->stripe_promotion_code_id)->times_redeemed)]);
        } catch (ApiErrorException) {
            return $coupon;
        }

        return $coupon;
    }

    /**
     * Get the Stripe products of the plans a code is limited to.
     *
     * @param  list<string>  $planIds
     *
     * @return list<string>
     *
     * @throws AdminRefused
     */
    private function products(array $planIds): array
    {
        $products = [];

        foreach (Plan::query()->whereKey($planIds)->get() as $plan) {
            $products[] = $plan->stripe_product_id ?? throw new AdminRefused("Plan [{$plan->slug}] has no Stripe product yet, so a code can't be limited to it. Sync it with Stripe first.", 422);
        }

        return $products;
    }
}
