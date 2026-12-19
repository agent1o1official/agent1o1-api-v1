<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\BillingSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const PRICING_API = '/api/super-admin/v1/pricing';

beforeEach(function (): void {
    $this->admin = superAdmin(SuperAdminRole::Finance);
    $this->headers = superAdminHeaders($this->admin);
});

it('makes a plan off sale, then puts it on sale', function (): void {
    $id = $this->postJson(PRICING_API.'/plans', ['name' => 'Team', 'slug' => 'team-x', 'credits_monthly' => 5000, 'price_monthly' => 4900], $this->headers)
        ->assertCreated()->assertJsonPath('data.is_active', false)->json('data.id');

    $this->postJson(PRICING_API."/plans/{$id}/activate", ['reason' => 'Launching the team plan'], $this->headers)->assertOk()->assertJsonPath('data.is_active', true);
    $this->patchJson(PRICING_API."/plans/{$id}", ['credits_monthly' => 6000, 'price_monthly' => 100], $this->headers)->assertUnprocessable();
    $this->patchJson(PRICING_API."/plans/{$id}", ['credits_monthly' => 6000], $this->headers)->assertOk()->assertJsonPath('data.credits_monthly', 6000);
});

it('changes a price for new buyers while old subscribers still map to the plan', function (): void {
    $stripe = fakePayments(['POST /v1/prices' => ['id' => 'price_new', 'object' => 'price'], 'POST /v1/prices/price_old' => ['id' => 'price_old', 'object' => 'price', 'active' => false]]);
    $plan = Plan::factory()->create(['price_monthly' => 2900, 'stripe_product_id' => 'prod_1', 'stripe_price_id_monthly' => 'price_old']);

    $this->putJson(PRICING_API."/plans/{$plan->id}/prices", stepUp($this->admin, ['prices' => ['monthly' => 3900]]), $this->headers)
        ->assertOk()->assertJsonPath('data.price_monthly', 3900)->assertJsonPath('data.stripe_price_id_monthly', 'price_new');

    expect(Plan::findByGatewayPrice(PaymentGateway::Stripe, 'price_old')?->id)->toBe($plan->id)
        ->and($plan->refresh()->intervalForGatewayPrice(PaymentGateway::Stripe, 'price_old')?->value)->toBe('monthly')
        ->and(collect($stripe->requests)->pluck('url')->all())->toContain('https://api.stripe.com/v1/prices/price_old');
});

it('makes the Stripe product and prices a plan lacks', function (): void {
    fakePayments(['POST /v1/products' => ['id' => 'prod_9', 'object' => 'product'], 'POST /v1/prices' => ['id' => 'price_9', 'object' => 'price']]);
    $plan = Plan::factory()->create(['price_monthly' => 2900, 'price_yearly' => 0]);

    $this->postJson(PRICING_API."/plans/{$plan->id}/sync/stripe", stepUp($this->admin), $this->headers)->assertOk()
        ->assertJsonPath('data.created.stripe_product_id', 'prod_9')->assertJsonPath('data.created.stripe_price_id_monthly', 'price_9');
});

it('deletes only a plan nobody had, and previews impact on subscribers', function (): void {
    $plan = Plan::factory()->create();
    Subscription::factory()->create(['plan_id' => $plan->id, 'workspace_id' => Workspace::factory()->create()->id]);

    $this->deleteJson(PRICING_API."/plans/{$plan->id}", ['reason' => 'Cleaning up old plans'], $this->headers)->assertStatus(409);
    $this->postJson(PRICING_API."/plans/{$plan->id}/preview", ['credits_monthly' => 10], $this->headers)->assertOk()->assertJsonPath('data.credits_monthly.to', 10);

    $unused = Plan::factory()->create();
    $this->deleteJson(PRICING_API."/plans/{$unused->id}", ['reason' => 'Cleaning up old plans'], $this->headers)->assertNoContent();
});

it('refuses a plan price or credit pack that leaves less than the margin floor', function (): void {
    $plan = Plan::factory()->create(['slug' => 'team', 'price_monthly' => 4900, 'credits_monthly' => 5000]);

    $this->putJson(PRICING_API."/plans/{$plan->id}/prices", stepUp($this->admin, ['prices' => ['monthly' => 2900]]), $this->headers)
        ->assertUnprocessable()->assertJsonPath('message', 'This leaves a margin under the 30% floor: team (monthly) at 11%.');
    $this->patchJson(PRICING_API."/plans/{$plan->id}", ['credits_monthly' => 9000], $this->headers)->assertUnprocessable();
    $this->postJson(PRICING_API.'/packs', ['key' => 'cheap', 'label' => 'Cheap', 'credits' => 50000, 'price_cents' => 2000], $this->headers)->assertUnprocessable();

    expect($plan->refresh()->price_monthly)->toBe(4900)->and($plan->credits_monthly)->toBe(5000);
});

it('reports what is on sale under the margin floor', function (): void {
    Plan::factory()->create(['slug' => 'starter', 'price_monthly' => 1000, 'credits_monthly' => 2000, 'is_active' => true]);

    $this->artisan('billing:margin-check')->expectsOutputToContain('starter')->assertFailed();

    Plan::query()->update(['price_monthly' => 5000]);
    $this->artisan('billing:margin-check')->assertSuccessful();
});

it('manages credit packs and keeps the price list from support', function (): void {
    $id = $this->postJson(PRICING_API.'/packs', ['key' => 'mega', 'label' => 'Mega pack', 'credits' => 10000, 'price_cents' => 9900], $this->headers)->assertCreated()->json('data.id');
    $this->deleteJson(PRICING_API."/packs/{$id}", [], $this->headers)->assertNoContent();

    $support = superAdmin(SuperAdminRole::Support);
    $this->postJson(PRICING_API.'/packs', ['key' => 'x', 'label' => 'X', 'credits' => 1, 'price_cents' => 100], superAdminHeaders($support))->assertForbidden();
    $this->getJson(PRICING_API.'/changes', $this->headers)->assertOk()->assertJsonCount(2, 'data');
});

it('creates a discount code in Stripe, switches it off and offers codes at checkout', function (): void {
    $stripe = fakePayments([
        'POST /v1/coupons' => ['id' => 'co_1', 'object' => 'coupon'],
        'POST /v1/promotion_codes' => ['id' => 'promo_1', 'object' => 'promotion_code'],
        'POST /v1/promotion_codes/promo_1' => ['id' => 'promo_1', 'object' => 'promotion_code', 'active' => false],
        'GET /v1/promotion_codes/promo_1' => ['id' => 'promo_1', 'object' => 'promotion_code', 'times_redeemed' => 4],
    ]);

    $id = $this->postJson(PRICING_API.'/coupons', stepUp($this->admin, ['code' => 'LAUNCH20', 'name' => 'Launch', 'percent_off' => 20, 'duration' => 'repeating', 'duration_in_months' => 3]), $this->headers)
        ->assertCreated()->assertJsonPath('data.stripe_promotion_code_id', 'promo_1')->json('data.id');
    $this->getJson(PRICING_API."/coupons/{$id}", $this->headers)->assertOk()->assertJsonPath('data.times_redeemed', 4);
    $this->getJson(PRICING_API.'/overview', $this->headers)->assertOk()->assertJsonPath('data.coupons.active', 1);

    $this->postJson(PRICING_API."/coupons/{$id}/deactivate", stepUp($this->admin), $this->headers)->assertOk()->assertJsonPath('data.is_active', false);
    expect(collect($stripe->requests)->pluck('url')->all())->toContain('https://api.stripe.com/v1/promotion_codes/promo_1');
});

it('switches an interval off for every plan and changes credit rules', function (): void {
    $plan = Plan::factory()->create(['price_yearly' => 29000, 'enabled_intervals' => ['monthly', 'yearly']]);

    $this->putJson(PRICING_API.'/intervals', stepUp($this->admin, ['yearly' => false]), $this->headers)->assertOk()->assertJsonPath('data.yearly', false);
    $this->putJson(PRICING_API.'/credit-policies', stepUp($this->admin, ['trials' => ['one_per_card' => false], 'guardrails' => ['free_tier_daily_budget_usd' => 12.5]]), $this->headers)
        ->assertOk()->assertJsonPath('data.trials.one_per_card', false)->assertJsonPath('data.guardrails.free_tier_daily_budget_usd', 12.5);

    config()->set('billing.intervals.yearly', true);
    resolve(BillingSettings::class)->apply();

    expect(BillingInterval::Yearly->isEnabledGlobally())->toBeFalse()
        ->and(config('billing.trials.one_per_card'))->toBeFalse();

    $this->putJson(PRICING_API."/plans/{$plan->id}/razorpay", stepUp($this->admin, ['razorpay_plan_id_monthly' => 'plan_Rz1']), $this->headers)->assertOk();
    expect($plan->refresh()->razorpay_plan_id_monthly)->toBe('plan_Rz1');
});
