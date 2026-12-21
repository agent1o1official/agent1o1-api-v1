<?php

declare(strict_types=1);

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanGrantStatus;
use App\Models\Billing\CreditPack;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\PricingCoupon;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Stripe\ApiRequestor;
use Tests\Fakes\FakeStripeHttpClient;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans', 'credit-packs');
    Plan::query()->update(collect(BillingInterval::cases())
        ->flatMap(fn (BillingInterval $interval): array => array_filter([$interval->gatewayPriceColumn(PaymentGateway::Stripe), $interval->gatewayPriceColumn(PaymentGateway::Razorpay)]))
        ->mapWithKeys(fn (string $column): array => [$column => null])
        ->all());

    config()->set('payments.gateways.stripe.secret', 'sk_test_123');
    config()->set('payments.gateways.razorpay', [...config()->array('payments.gateways.razorpay'), 'enabled' => true, 'key_id' => 'rzp_test', 'key_secret' => 'rzp_secret']);

    ApiRequestor::setHttpClient(new FakeStripeHttpClient([
        'POST /v1/customers' => ['id' => 'cus_123', 'object' => 'customer'],
        'POST /v1/checkout/sessions' => ['id' => 'cs_123', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/cs_123'],
    ]));
    Http::preventStrayRequests();

    $this->workspace = Workspace::factory()->create();
    Passport::actingAs($this->workspace->owner);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

/** Put the workspace on the Pro plan through a subscription. */
function subscribeToPro(Workspace $workspace): void
{
    Subscription::factory()->for($workspace)->create(['plan_id' => Plan::query()->where('slug', 'pro')->value('id')]);
}

/**
 * Build a Stripe event that a one-off checkout was paid.
 *
 * @return array<string, mixed>
 */
function paidCheckoutEvent(string $eventId, string $type, string $purchaseId): array
{
    return ['id' => $eventId, 'type' => 'checkout.session.completed', 'data' => ['object' => [
        'id' => 'cs_123', 'payment_status' => 'paid', 'payment_intent' => 'pi_123', 'customer' => 'cus_123',
        'metadata' => ['type' => $type, 'purchase_id' => $purchaseId],
    ]]];
}

it('sells credit packs only to plans that include them', function (): void {
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing/credit-packs")
        ->assertJsonPath('data.packs.0.available', false);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/credit-packs/checkout", ['pack_key' => 'small'])
        ->assertForbidden()
        ->assertJsonPath('errors.feature', 'credit_packs');
});

it('adds a paid pack as credits that never expire, once', function (): void {
    subscribeToPro($this->workspace);

    $packId = $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/credit-packs/checkout", ['pack_key' => 'medium', 'gateway' => 'stripe'])
        ->assertCreated()
        ->assertJsonPath('data.credit_pack.status', 'pending')
        ->json('data.credit_pack.id');

    $event = paidCheckoutEvent('evt_1', 'credit_pack', (string) $packId);
    $this->postJson('/api/stripe/webhook', $event)->assertOk();
    $this->postJson('/api/stripe/webhook', $event)->assertSeeText('Webhook already processed.');

    expect(CreditPack::query()->sole()->status)->toBe(CreditPackStatus::Active)
        ->and(resolve(CreditGate::class)->available($this->workspace))->toBe(15000 + 5000);
});

it('takes a refunded pack back and turns what was spent into debt', function (): void {
    subscribeToPro($this->workspace);
    $pack = $this->workspace->creditPacks()->create(['pack_key' => 'small', 'credits_amount' => 1000, 'price_cents' => 900, 'currency' => 'usd']);
    $this->postJson('/api/stripe/webhook', paidCheckoutEvent('evt_1', 'credit_pack', $pack->id));

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_2', 'type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_123']]])->assertOk();

    expect($pack->fresh()?->status)->toBe(CreditPackStatus::Refunded)
        ->and(resolve(CreditGate::class)->available($this->workspace))->toBe(15000);
});

it('keeps a pack refunded when the refund arrives before the checkout confirmation', function (): void {
    subscribeToPro($this->workspace);
    $pack = $this->workspace->creditPacks()->create(['pack_key' => 'small', 'credits_amount' => 1000, 'price_cents' => 900, 'currency' => 'usd']);

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_1', 'type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_123']]])->assertOk();
    $this->postJson('/api/stripe/webhook', paidCheckoutEvent('evt_2', 'credit_pack', $pack->id))->assertOk();
    $this->postJson('/api/stripe/webhook', paidCheckoutEvent('evt_3', 'credit_pack', $pack->id))->assertOk();

    expect($pack->fresh()?->status)->toBe(CreditPackStatus::Refunded)
        ->and(resolve(CreditGate::class)->available($this->workspace))->toBe(15000);
});

it('puts the workspace on a plan it bought for life', function (): void {
    config()->set('billing.intervals.lifetime', true);
    Plan::query()->where('slug', 'pro')->update(['stripe_price_id_lifetime' => 'price_pro_lifetime', 'enabled_intervals' => null]);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", [
        'plan_id' => Plan::query()->where('slug', 'pro')->value('id'), 'interval' => 'lifetime', 'gateway' => 'stripe',
    ])->assertOk()->assertJsonPath('data.checkout_url', 'https://checkout.stripe.com/cs_123');

    $grant = PlanGrant::query()->sole();
    expect($grant->status)->toBe(PlanGrantStatus::Pending)
        ->and($this->workspace->currentPlan()?->slug)->toBe('free');

    $this->postJson('/api/stripe/webhook', paidCheckoutEvent('evt_1', 'plan_grant', $grant->id))->assertOk();

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing")
        ->assertJsonPath('data.current_plan.slug', 'pro')
        ->assertJsonPath('data.plan_grant.source', 'lifetime_purchase')
        ->assertJsonPath('data.credits.available', 15000);
});

it('lets a lifetime buyer enter a promotion code while a coupon is on offer', function (): void {
    config()->set('billing.intervals.lifetime', true);
    Plan::query()->where('slug', 'pro')->update(['stripe_price_id_lifetime' => 'price_pro_lifetime', 'enabled_intervals' => null]);
    PricingCoupon::query()->create(['code' => 'LAUNCH', 'name' => 'Launch', 'percent_off' => 20, 'duration' => 'once', 'is_active' => true]);
    $stripe = new FakeStripeHttpClient([
        'POST /v1/customers' => ['id' => 'cus_123', 'object' => 'customer'],
        'POST /v1/checkout/sessions' => ['id' => 'cs_123', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/cs_123'],
    ]);
    ApiRequestor::setHttpClient($stripe);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", [
        'plan_id' => Plan::query()->where('slug', 'pro')->value('id'), 'interval' => 'lifetime', 'gateway' => 'stripe',
    ])->assertOk();

    $session = collect($stripe->requests)->firstWhere('url', 'https://api.stripe.com/v1/checkout/sessions');
    expect($session['params']['allow_promotion_codes'] ?? null)->toBe('true');
});

it('confirms a razorpay pack purchase once razorpay says the order is paid', function (): void {
    subscribeToPro($this->workspace);
    Http::fake([
        'api.razorpay.com/v1/orders' => Http::response(['id' => 'order_1', 'status' => 'created']),
        'api.razorpay.com/v1/orders/order_1' => Http::response(['id' => 'order_1', 'status' => 'paid']),
    ]);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/credit-packs/checkout", ['pack_key' => 'small', 'gateway' => 'razorpay'])
        ->assertJsonPath('data.checkout.flow', 'modal')
        ->assertJsonPath('data.checkout.options.order_id', 'order_1');

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/razorpay/confirm", [
        'razorpay_order_id' => 'order_1',
        'razorpay_payment_id' => 'pay_1',
        'razorpay_signature' => hash_hmac('sha256', 'order_1|pay_1', 'rzp_secret'),
    ])->assertOk()->assertJsonPath('data.credit_pack.status', 'active');

    expect(resolve(CreditGate::class)->available($this->workspace))->toBe(15000 + 1000);
});
