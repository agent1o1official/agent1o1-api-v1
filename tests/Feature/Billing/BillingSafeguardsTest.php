<?php

declare(strict_types=1);

use App\Actions\Billing\BillOverage;
use App\Actions\Billing\CheckoutLifetimePlan;
use App\Actions\Billing\CheckoutSubscription;
use App\Actions\Billing\DeductCredits;
use App\Actions\Billing\UpdateCreditOverage;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\ChargeUnconfirmed;
use App\Models\Auth\User;
use App\Models\Billing\OverageInvoice;
use App\Models\Billing\Plan;
use App\Models\Billing\ProcessedWebhookEvent;
use App\Models\Billing\Subscription;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Stripe\ApiRequestor;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    Notification::fake();
    $this->stripe = fakePayments([
        'POST /v1/customers' => ['id' => 'cus_123', 'object' => 'customer'],
        'POST /v1/checkout/sessions' => ['id' => 'cs_123', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/cs_123'],
        'POST /v1/checkout/sessions/cs_123/expire' => ['id' => 'cs_123', 'object' => 'checkout.session', 'status' => 'expired'],
    ]);
    Plan::query()->where('slug', 'pro')->update(['stripe_price_id_monthly' => 'price_pro', 'razorpay_plan_id_monthly' => 'plan_pro']);
    $this->workspace = Workspace::factory()->create();
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

/** Put the workspace on a plan with a running monthly subscription. */
function subscriptionOn(Workspace $workspace, string $slug, PaymentGateway $gateway = PaymentGateway::Stripe, SubscriptionStatus $status = SubscriptionStatus::Active): Subscription
{
    return Subscription::factory()->for($workspace)->create([
        'plan_id' => Plan::query()->where('slug', $slug)->value('id'),
        'gateway' => $gateway,
        'status' => $status,
        'current_period_starts_at' => now(),
        'current_period_ends_at' => now()->addMonthNoOverflow(),
    ]);
}

it('takes over an event whose worker died, and turns away one still being handled', function (): void {
    ProcessedWebhookEvent::query()->create(['gateway' => PaymentGateway::Stripe, 'event_id' => 'evt_1', 'type' => 'unhandled', 'processed_at' => now()]);
    $event = ['id' => 'evt_1', 'type' => 'unhandled', 'data' => ['object' => []]];

    $this->postJson('/api/stripe/webhook', $event)->assertConflict();

    $this->travel(11)->minutes();
    $this->postJson('/api/stripe/webhook', $event)->assertSeeText('Webhook handled.');
    $this->postJson('/api/stripe/webhook', $event)->assertSeeText('Webhook already processed.');
});

it('keeps what was spent when the same subscription restarts its cycle early', function (): void {
    $this->travelTo('2027-01-01 12:00:00');
    $subscription = subscriptionOn($this->workspace, 'starter');
    resolve(DeductCredits::class)->handle($this->workspace, 4000, User::factory()->create());

    $this->travelTo('2027-01-10 12:00:00');
    $subscription->update(['current_period_starts_at' => now(), 'current_period_ends_at' => now()->addYear()]);
    resolve(UsagePeriods::class)->sync($this->workspace->fresh());

    expect(resolve(CreditWallet::class)->balance($this->workspace->fresh()))->toBe(500);
});

it('expires the last checkout before opening another', function (): void {
    $pro = Plan::query()->where('slug', 'pro')->sole();

    resolve(CheckoutSubscription::class)->handle($this->workspace, $pro, BillingInterval::Monthly, gateway: PaymentGateway::Stripe);
    resolve(CheckoutSubscription::class)->handle($this->workspace, $pro, BillingInterval::Monthly, gateway: PaymentGateway::Stripe);

    expect(collect($this->stripe->requests)->pluck('url'))->toContain('https://api.stripe.com/v1/checkout/sessions/cs_123/expire');
});

it('cancels an unpaid razorpay checkout when stripe is chosen instead', function (): void {
    Http::fake(['api.razorpay.com/v1/subscriptions/sub_pending/cancel' => Http::response(['id' => 'sub_pending', 'status' => 'cancelled'])]);
    $pending = subscriptionOn($this->workspace, 'pro', PaymentGateway::Razorpay, SubscriptionStatus::Incomplete);
    $pending->update(['gateway_id' => 'sub_pending']);

    resolve(CheckoutSubscription::class)->handle($this->workspace, Plan::query()->where('slug', 'pro')->sole(), BillingInterval::Monthly, gateway: PaymentGateway::Stripe);

    expect($pending->fresh()?->status)->toBe(SubscriptionStatus::IncompleteExpired);
});

it('will not sell a plan for life while a subscription renews', function (): void {
    config()->set('billing.intervals.lifetime', true);
    Plan::query()->where('slug', 'pro')->update(['stripe_price_id_lifetime' => 'price_life', 'enabled_intervals' => null]);
    subscriptionOn($this->workspace, 'pro');

    resolve(CheckoutLifetimePlan::class)->handle($this->workspace, Plan::query()->where('slug', 'pro')->sole(), User::factory()->create(), PaymentGateway::Stripe);
})->throws(BillingRequestRejected::class, 'Cancel your subscription');

it('will not sell a private plan', function (): void {
    Plan::query()->where('slug', 'pro')->update(['is_public' => false]);

    resolve(CheckoutSubscription::class)->handle($this->workspace, Plan::query()->where('slug', 'pro')->sole(), BillingInterval::Monthly, gateway: PaymentGateway::Stripe);
})->throws(BillingRequestRejected::class, 'is not on sale');

it('refuses overage during a trial', function (): void {
    subscriptionOn($this->workspace, 'starter', status: SubscriptionStatus::Trialing);

    resolve(UpdateCreditOverage::class)->handle($this->workspace, true, null, false);
})->throws(BillingRequestRejected::class, 'paid, active subscription');

it('keeps overage billed when razorpay never answers, past an unfinished checkout elsewhere', function (): void {
    Http::fake(['api.razorpay.com/v1/subscriptions/sub_live/addons' => Http::response([], 500)]);
    subscriptionOn($this->workspace, 'starter', PaymentGateway::Razorpay)->update(['gateway_id' => 'sub_live']);
    subscriptionOn($this->workspace, 'starter', status: SubscriptionStatus::Incomplete);
    UsagePeriod::query()->create(['workspace_id' => $this->workspace->id, 'starts_at' => now()->subMonths(2), 'ends_at' => now()->subMonth(), 'overage_credits_used' => 1000]);

    expect(fn () => resolve(BillOverage::class)->handle($this->workspace))->toThrow(ChargeUnconfirmed::class);

    expect(OverageInvoice::query()->sole()->status)->toBe('unconfirmed')
        ->and(UsagePeriod::query()->sole()->overage_credits_billed)->toBe(1000);
});
