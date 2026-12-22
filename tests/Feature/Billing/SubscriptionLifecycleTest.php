<?php

declare(strict_types=1);

use App\Actions\Billing\ApplySubscriptionUpdate;
use App\Data\Billing\PaymentCard;
use App\Data\Billing\SubscriptionUpdate;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\ClaimDecision;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Models\Billing\SubscriptionCancellation;
use App\Models\Billing\TrialClaim;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\PaymentFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Stripe\ApiRequestor;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    Notification::fake();
    $this->stripe = fakePayments([
        'POST /v1/customers' => ['id' => 'cus_123', 'object' => 'customer'],
        'POST /v1/checkout/sessions' => ['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/cs_1'],
        'POST /v1/subscriptions/sub_123' => ['id' => 'sub_123', 'object' => 'subscription', 'status' => 'active', 'cancel_at_period_end' => true, 'current_period_end' => now()->addWeek()->getTimestamp()],
    ]);
    $this->workspace = Workspace::factory()->create();
    $this->pro = Plan::query()->where('slug', 'pro')->sole();
    Passport::actingAs($this->workspace->owner);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

/**
 * Build what a gateway reports about a trialing Razorpay subscription.
 */
function razorpayTrialUpdate(Workspace $workspace, ?PaymentCard $card): SubscriptionUpdate
{
    return new SubscriptionUpdate(PaymentGateway::Razorpay, [
        'gateway_id' => 'sub_rzp',
        'gateway_customer_id' => null,
        'gateway_price' => null,
        'status' => SubscriptionStatus::Trialing,
        'interval' => BillingInterval::Monthly,
        'plan_id' => null,
        'trial_ends_at' => now()->addWeek(),
        'ends_at' => null,
        'current_period_starts_at' => null,
        'current_period_ends_at' => null,
    ], $workspace->id, card: $card);
}

it('sells a plan for life to a workspace that only holds it for a limited time', function (): void {
    config()->set('billing.intervals.lifetime', true);
    $this->pro->update(['price_lifetime' => 29900, 'stripe_price_id_lifetime' => 'price_pro_life', 'enabled_intervals' => null]);
    PlanGrant::query()->create(['workspace_id' => $this->workspace->id, 'plan_id' => $this->pro->id, 'source' => PlanGrantSource::Manual, 'status' => PlanGrantStatus::Active, 'price_cents' => 0, 'currency' => 'USD', 'granted_at' => now(), 'expires_at' => now()->addMonth()]);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->pro->id, 'interval' => 'lifetime'])
        ->assertOk();
});

it('refuses to move a cancelled razorpay subscription to another plan', function (): void {
    $this->pro->update(['razorpay_plan_id_monthly' => 'plan_pro']);
    $subscription = Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'gateway' => PaymentGateway::Razorpay, 'gateway_id' => 'sub_rzp', 'ends_at' => now()->addWeek()]);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->pro->id, 'interval' => 'monthly'])
        ->assertStatus(409);

    Http::assertNothingSent();
    expect($subscription->fresh()?->ends_at)->not->toBeNull();
});

it('records one cancellation however often cancel is asked for', function (): void {
    Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'gateway_id' => 'sub_123']);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/cancel")->assertOk();
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/cancel")->assertStatus(409);

    expect(SubscriptionCancellation::query()->count())->toBe(1);
});

it('reminds again once the end of a subscription moves', function (): void {
    $subscription = Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'ends_at' => now()->addDay()]);
    $subscription->forceFill(['end_reminded_at' => now()])->save();

    $subscription->forceFill(['ends_at' => null])->save();

    expect($subscription->fresh()?->end_reminded_at)->toBeNull();
});

it('ignores a delayed incomplete snapshot of a subscription that has since started', function (): void {
    $subscription = Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'gateway_id' => 'sub_123']);

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_late', 'type' => 'customer.subscription.created', 'data' => ['object' => ['id' => 'sub_123', 'customer' => 'cus_123', 'status' => 'incomplete']]])
        ->assertOk();

    expect($subscription->fresh()?->status)->toBe(SubscriptionStatus::Active);
});

it('checks the card of a trial that started before the card was reported', function (): void {
    Http::fake(['api.razorpay.com/v1/subscriptions/sub_rzp/cancel' => Http::response(['id' => 'sub_rzp', 'status' => 'cancelled'])]);
    $apply = resolve(ApplySubscriptionUpdate::class);

    $apply->handle(razorpayTrialUpdate($this->workspace, null));

    expect(TrialClaim::query()->sole()->decision)->toBe(ClaimDecision::Granted);

    $apply->handle(razorpayTrialUpdate($this->workspace, new PaymentCard(null, 'prepaid')));

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/subscriptions/sub_rzp/cancel'));
    expect(TrialClaim::query()->sole()->decision)->toBe(ClaimDecision::Denied);
});

it('opens no dunning cycle on a subscription for a failed invoice that names none', function (): void {
    BillingCustomer::query()->create(['workspace_id' => $this->workspace->id, 'gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_123']);
    $subscription = Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'gateway_id' => 'sub_123']);

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_overage', 'type' => 'invoice.payment_failed', 'data' => ['object' => ['id' => 'in_overage', 'customer' => 'cus_123', 'attempt_count' => 1]]])
        ->assertOk();

    expect($subscription->fresh()?->dunning_started_at)->toBeNull();
    Notification::assertSentTo($this->workspace->owner, PaymentFailed::class, fn (PaymentFailed $notification): bool => ! str_contains((string) $notification->body, 'paused'));
});

it('ignores a late payment failure for a subscription that has ended', function (): void {
    $subscription = Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'gateway_id' => 'sub_123', 'status' => SubscriptionStatus::Canceled]);

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_old', 'type' => 'invoice.payment_failed', 'data' => ['object' => ['id' => 'in_1', 'customer' => 'cus_123', 'subscription' => 'sub_123', 'attempt_count' => 4]]])
        ->assertOk();

    expect($subscription->fresh()?->dunning_started_at)->toBeNull();
    Notification::assertNothingSent();
});
