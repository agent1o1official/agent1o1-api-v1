<?php

declare(strict_types=1);

use App\Data\Billing\PaymentReversed;
use App\Data\Billing\WebhookDelivery;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\PaymentFailed;
use App\Notifications\Billing\SubscriptionCanceled;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Billing\Payments\Razorpay\RazorpayWebhookHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Stripe\ApiRequestor;
use Tests\Fakes\FakeStripeHttpClient;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    Plan::query()->update(collect(BillingInterval::cases())
        ->flatMap(fn (BillingInterval $interval): array => array_filter([$interval->gatewayPriceColumn(PaymentGateway::Stripe), $interval->gatewayPriceColumn(PaymentGateway::Razorpay)]))
        ->mapWithKeys(fn (string $column): array => [$column => null])
        ->all());
    Plan::query()->where('slug', 'pro')->update(['stripe_price_id_monthly' => 'price_pro_monthly', 'razorpay_plan_id_monthly' => 'plan_pro_monthly']);

    ApiRequestor::setHttpClient(new FakeStripeHttpClient);
    Http::preventStrayRequests();

    config()->set('payments.gateways.stripe.secret', 'sk_test_123');
    config()->set('payments.gateways.razorpay', [...config()->array('payments.gateways.razorpay'), 'enabled' => true, 'key_id' => 'rzp_test', 'key_secret' => 'rzp_secret']);
    config()->set('app.frontend_url', 'https://beta.example.test');

    $this->workspace = Workspace::factory()->create(['slug' => 'acme']);
    $this->pro = Plan::query()->where('slug', 'pro')->sole();
    Passport::actingAs($this->workspace->owner);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

/**
 * Build a Stripe subscription event for the workspace.
 *
 * @param  array<string, mixed>  $overrides
 *
 * @return array<string, mixed>
 */
function stripeSubscriptionEvent(string $eventId, string $type, Workspace $workspace, array $overrides = []): array
{
    return [
        'id' => $eventId,
        'type' => $type,
        'data' => ['object' => [
            'id' => 'sub_123',
            'customer' => 'cus_123',
            'status' => 'active',
            'metadata' => ['workspace_id' => $workspace->id],
            'items' => ['data' => [['price' => ['id' => 'price_pro_monthly', 'recurring' => ['interval' => 'month', 'interval_count' => 1]]]]],
            'current_period_start' => now()->getTimestamp(),
            'current_period_end' => now()->addMonth()->getTimestamp(),
            ...$overrides,
        ]],
    ];
}

it('shows which gateways take payments and what each sells', function (): void {
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing/plans")
        ->assertJsonPath('data.payments.enabled', true)
        ->assertJsonPath('data.payments.gateways.*.id', ['stripe', 'razorpay'])
        ->assertJsonPath('data.plans.2.available_intervals', ['monthly'])
        ->assertJsonPath('data.plans.2.gateway_intervals', ['stripe' => ['monthly'], 'razorpay' => ['monthly']]);
});

it('opens a stripe checkout with the plan trial for a first subscription', function (): void {
    $stripe = new FakeStripeHttpClient([
        'POST /v1/customers' => ['id' => 'cus_123', 'object' => 'customer'],
        'POST /v1/checkout/sessions' => ['id' => 'cs_123', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/cs_123'],
    ]);
    ApiRequestor::setHttpClient($stripe);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->pro->id, 'interval' => 'monthly', 'gateway' => 'stripe'])
        ->assertOk()
        ->assertJsonPath('data.checkout.flow', 'redirect')
        ->assertJsonPath('data.checkout_url', 'https://checkout.stripe.com/cs_123');

    $session = collect($stripe->requests)->firstWhere('url', 'https://api.stripe.com/v1/checkout/sessions');

    expect(data_get($session, 'params.subscription_data.trial_period_days'))->toBe(14)
        ->and(data_get($session, 'params.success_url'))->toBe('https://beta.example.test/workspaces/acme/billing?checkout=success')
        ->and($this->workspace->billingCustomerId(PaymentGateway::Stripe))->toBe('cus_123');
});

it('sends a buyer who started checkout from onboarding back to its plan step, paid or not', function (): void {
    $stripe = new FakeStripeHttpClient([
        'POST /v1/customers' => ['id' => 'cus_123', 'object' => 'customer'],
        'POST /v1/checkout/sessions' => ['id' => 'cs_123', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/cs_123'],
    ]);
    ApiRequestor::setHttpClient($stripe);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->pro->id, 'interval' => 'monthly', 'gateway' => 'stripe', 'return_to' => 'onboarding'])->assertOk();

    $session = collect($stripe->requests)->firstWhere('url', 'https://api.stripe.com/v1/checkout/sessions');
    expect(data_get($session, 'params.success_url'))->toBe('https://beta.example.test/onboarding?step=choose_plan&checkout=success')
        ->and(data_get($session, 'params.cancel_url'))->toBe('https://beta.example.test/onboarding?step=choose_plan&checkout=cancel');
});

it('refuses to send a buyer back anywhere but billing or onboarding', function (): void {
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->pro->id, 'interval' => 'monthly', 'gateway' => 'stripe', 'return_to' => 'https://evil.test'])
        ->assertJsonValidationErrors('return_to');
});

it('refuses a plan that is not sold on the interval', function (): void {
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->pro->id, 'interval' => 'yearly', 'gateway' => 'stripe'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Plan [pro] is not sold yearly through Stripe.');
});

it('puts the workspace on the plan when stripe reports the subscription, and once only', function (): void {
    $event = stripeSubscriptionEvent('evt_1', 'customer.subscription.created', $this->workspace);

    $this->postJson('/api/stripe/webhook', $event)->assertOk()->assertSeeText('Webhook handled.');
    $this->postJson('/api/stripe/webhook', $event)->assertOk()->assertSeeText('Webhook already processed.');

    $subscription = Subscription::query()->sole();

    expect($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and($this->workspace->fresh()?->currentPlan()?->slug)->toBe('pro')
        ->and(resolve(CreditGate::class)->available($this->workspace->fresh() ?? $this->workspace))->toBe(15000);
});

it('drops the workspace back to free when stripe ends the subscription', function (): void {
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_1', 'customer.subscription.created', $this->workspace));
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_2', 'customer.subscription.deleted', $this->workspace));

    expect(Subscription::query()->sole()->status)->toBe(SubscriptionStatus::Canceled)
        ->and($this->workspace->fresh()?->currentPlan()?->slug)->toBe('free');
});

it('keeps a canceled stripe subscription canceled when an older active update arrives late', function (): void {
    Notification::fake();
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_1', 'customer.subscription.created', $this->workspace));
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_2', 'customer.subscription.deleted', $this->workspace));
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_3', 'customer.subscription.updated', $this->workspace))->assertOk();

    expect(Subscription::query()->sole()->status)->toBe(SubscriptionStatus::Canceled)
        ->and($this->workspace->fresh()?->currentPlan()?->slug)->toBe('free');

    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_4', 'customer.subscription.created', $this->workspace, ['id' => 'sub_456']));

    expect(Subscription::query()->where('gateway_id', 'sub_456')->sole()->status)->toBe(SubscriptionStatus::Active);
});

it('forgets a customer stripe deleted and ends the subscriptions it took with it', function (): void {
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_1', 'customer.subscription.created', $this->workspace));

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_2', 'type' => 'customer.deleted', 'data' => ['object' => ['id' => 'cus_123', 'object' => 'customer', 'deleted' => true]]])
        ->assertOk();

    expect($this->workspace->billingCustomerId(PaymentGateway::Stripe))->toBeNull()
        ->and(Subscription::query()->sole()->status)->toBe(SubscriptionStatus::Canceled)
        ->and($this->workspace->fresh()?->currentPlan()?->slug)->toBe('free');
});

it('ignores a deleted stripe customer it never knew', function (): void {
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_1', 'customer.subscription.created', $this->workspace));

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_2', 'type' => 'customer.deleted', 'data' => ['object' => ['id' => 'cus_other', 'object' => 'customer', 'deleted' => true]]])
        ->assertOk();

    expect($this->workspace->billingCustomerId(PaymentGateway::Stripe))->toBe('cus_123')
        ->and(Subscription::query()->sole()->status)->toBe(SubscriptionStatus::Active);
});

it('tracks each failed charge stripe retries, tells admins once per attempt, and clears once paid', function (): void {
    Notification::fake();
    $failed = fn (string $id, int $attempt): array => ['id' => $id, 'type' => 'invoice.payment_failed', 'data' => ['object' => ['id' => 'in_1', 'customer' => 'cus_123', 'subscription' => 'sub_123', 'attempt_count' => $attempt, 'next_payment_attempt' => now()->addDays(3)->getTimestamp()]]];
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_1', 'customer.subscription.created', $this->workspace));
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_2', 'customer.subscription.updated', $this->workspace, ['status' => 'past_due']));
    $this->postJson('/api/stripe/webhook', $failed('evt_3', 1));
    $this->postJson('/api/stripe/webhook', $failed('evt_4', 2));

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing")
        ->assertJsonPath('data.dunning.attempts', 2)
        ->assertJsonPath('data.dunning.invoice_id', 'in_1');
    $keys = Notification::sent($this->workspace->owner, PaymentFailed::class)->map(fn (PaymentFailed $notification): ?string => $notification->idempotencyKey())->unique()->values();
    expect($keys)->toHaveCount(2);

    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_5', 'customer.subscription.updated', $this->workspace));
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing")->assertJsonPath('data.dunning', null);
});

it('tells admins about a failed charge that belongs to no subscription', function (): void {
    Notification::fake();
    BillingCustomer::query()->create(['workspace_id' => $this->workspace->id, 'gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_nosub']);

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_1', 'type' => 'invoice.payment_failed', 'data' => ['object' => ['id' => 'in_1', 'customer' => 'cus_nosub', 'attempt_count' => 1]]])->assertOk();

    Notification::assertSentTo($this->workspace->owner, PaymentFailed::class, fn (PaymentFailed $notification): bool => $notification->data['invoice_id'] === 'in_1');
    expect(Subscription::query()->count())->toBe(0);
});

it('says a subscription ended after failed payments, and not when the customer simply cancelled', function (): void {
    Notification::fake();
    $failed = ['id' => 'evt_2', 'type' => 'invoice.payment_failed', 'data' => ['object' => ['id' => 'in_1', 'customer' => 'cus_123', 'subscription' => 'sub_123', 'attempt_count' => 4]]];
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_1', 'customer.subscription.created', $this->workspace));
    $this->postJson('/api/stripe/webhook', $failed);
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_3', 'customer.subscription.deleted', $this->workspace));

    Notification::assertSentTo($this->workspace->owner, SubscriptionCanceled::class, fn (SubscriptionCanceled $notification): bool => $notification->data['after_failed_payments'] === true);
    expect(Subscription::query()->sole()->dunning_started_at)->toBeNull();

    Notification::fake();
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_4', 'customer.subscription.created', $this->workspace, ['id' => 'sub_456']));
    $this->postJson('/api/stripe/webhook', stripeSubscriptionEvent('evt_5', 'customer.subscription.deleted', $this->workspace, ['id' => 'sub_456']));

    Notification::assertSentTo($this->workspace->owner, SubscriptionCanceled::class, fn (SubscriptionCanceled $notification): bool => $notification->data['after_failed_payments'] === false);
});

it('refuses webhooks with a bad signature once a secret is set', function (): void {
    config()->set('payments.gateways.stripe.webhook.secret', 'whsec_test');
    $payload = (string) json_encode(stripeSubscriptionEvent('evt_1', 'customer.subscription.created', $this->workspace));
    $timestamp = now()->getTimestamp();

    $this->call('POST', '/api/stripe/webhook', server: ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=bad", 'CONTENT_TYPE' => 'application/json'], content: $payload)
        ->assertForbidden();

    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

    $this->call('POST', '/api/stripe/webhook', server: ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}", 'CONTENT_TYPE' => 'application/json'], content: $payload)
        ->assertOk();
});

it('opens a razorpay checkout modal and confirms it from the signed payment', function (): void {
    Http::fake([
        'api.razorpay.com/v1/subscriptions' => Http::response(['id' => 'sub_rzp', 'plan_id' => 'plan_pro_monthly', 'status' => 'created', 'notes' => ['workspace_id' => $this->workspace->id]]),
        'api.razorpay.com/v1/subscriptions/sub_rzp' => Http::response([
            'id' => 'sub_rzp', 'plan_id' => 'plan_pro_monthly', 'status' => 'active', 'customer_id' => 'cust_rzp',
            'current_start' => now()->getTimestamp(), 'current_end' => now()->addMonth()->getTimestamp(),
            'notes' => ['workspace_id' => $this->workspace->id],
        ]),
    ]);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->pro->id, 'interval' => 'monthly', 'gateway' => 'razorpay'])
        ->assertOk()
        ->assertJsonPath('data.checkout.flow', 'modal')
        ->assertJsonPath('data.checkout.options.subscription_id', 'sub_rzp');

    expect(Subscription::query()->sole()->status)->toBe(SubscriptionStatus::Incomplete);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/razorpay/confirm", [
        'razorpay_subscription_id' => 'sub_rzp', 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => 'forged',
    ])->assertUnprocessable();

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/razorpay/confirm", [
        'razorpay_subscription_id' => 'sub_rzp',
        'razorpay_payment_id' => 'pay_1',
        'razorpay_signature' => hash_hmac('sha256', 'pay_1|sub_rzp', 'rzp_secret'),
    ])->assertOk()->assertJsonPath('data.subscription.status', 'active');

    expect($this->workspace->fresh()?->currentPlan()?->slug)->toBe('pro');
});

it('opens a dunning cycle when a razorpay renewal fails and tells admins once', function (): void {
    Notification::fake();
    config()->set('payments.gateways.razorpay.webhook_secret');
    Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'gateway' => PaymentGateway::Razorpay, 'gateway_id' => 'sub_rzp', 'status' => SubscriptionStatus::Active]);
    $pending = ['event' => 'subscription.pending', 'payload' => [
        'subscription' => ['entity' => ['id' => 'sub_rzp', 'plan_id' => 'plan_pro_monthly', 'status' => 'pending', 'customer_id' => 'cust_rzp', 'notes' => ['workspace_id' => $this->workspace->id]]],
        'payment' => ['entity' => ['id' => 'pay_2', 'invoice_id' => 'inv_rzp']],
    ]];

    $this->postJson('/api/razorpay/webhook', $pending, ['X-Razorpay-Event-Id' => 'rzp_evt_1'])->assertOk()->assertSeeText('Webhook handled.');

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing")
        ->assertJsonPath('data.dunning.attempts', 1)
        ->assertJsonPath('data.dunning.invoice_id', 'inv_rzp');
    expect(Notification::sent($this->workspace->owner, PaymentFailed::class)->map(fn (PaymentFailed $notification): ?string => $notification->idempotencyKey())->unique())->toHaveCount(1);
});

it('keeps a razorpay cancellation scheduled for the cycle end when a later webhook leaves it out', function (): void {
    config()->set('payments.gateways.razorpay.webhook_secret');
    $endsAt = now()->addWeek()->startOfSecond();
    $subscription = Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'gateway' => PaymentGateway::Razorpay, 'gateway_id' => 'sub_rzp', 'status' => SubscriptionStatus::Active, 'ends_at' => $endsAt]);

    $this->postJson('/api/razorpay/webhook', ['event' => 'subscription.updated', 'payload' => [
        'subscription' => ['entity' => ['id' => 'sub_rzp', 'plan_id' => 'plan_pro_monthly', 'status' => 'active', 'customer_id' => 'cust_rzp', 'notes' => ['workspace_id' => $this->workspace->id]]],
    ]], ['X-Razorpay-Event-Id' => 'rzp_evt_1'])->assertOk();

    expect($subscription->fresh()?->ends_at?->equalTo($endsAt))->toBeTrue();
});

it('cancels a razorpay subscription at the cycle end and says it cannot be resumed', function (): void {
    $subscription = Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'gateway' => PaymentGateway::Razorpay, 'gateway_id' => 'sub_rzp']);
    Http::fake(['api.razorpay.com/v1/subscriptions/sub_rzp/cancel' => Http::response([
        'id' => 'sub_rzp', 'status' => 'active', 'plan_id' => 'plan_pro_monthly', 'current_end' => now()->addWeek()->getTimestamp(),
    ])]);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/cancel")
        ->assertOk()
        ->assertJsonPath('data.subscription.on_grace_period', true)
        ->assertJsonPath('data.subscription.capabilities.resume', false);

    expect($subscription->fresh()?->ends_at?->isFuture())->toBeTrue();

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/resume")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Razorpay does not support undoing a scheduled cancellation.');
});

it('re-syncs a trial that ended while its webhook was missed, and leaves running trials alone', function (): void {
    $ended = Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'gateway' => PaymentGateway::Razorpay, 'gateway_id' => 'sub_ended', 'status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->subHour()]);
    $running = Subscription::factory()->create(['plan_id' => $this->pro->id, 'gateway' => PaymentGateway::Razorpay, 'gateway_id' => 'sub_running', 'status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->addDay()]);
    Http::fake(['api.razorpay.com/v1/subscriptions/sub_ended' => Http::response(['id' => 'sub_ended', 'plan_id' => 'plan_pro_monthly', 'status' => 'halted'])]);

    $this->artisan('billing:sync-ended-trials')->assertSuccessful();

    expect($ended->fresh()?->status)->not->toBe(SubscriptionStatus::Trialing)
        ->and($running->fresh()?->status)->toBe(SubscriptionStatus::Trialing)
        ->and($this->workspace->fresh()?->currentPlan()?->slug)->toBe('free');
});

it('lets only admins start a checkout', function (): void {
    $editor = User::factory()->create();
    $this->workspace->members()->create(['user_id' => $editor->id, 'role' => Role::Editor]);
    Passport::actingAs($editor);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->pro->id, 'interval' => 'monthly'])
        ->assertForbidden();
});

it('re-reads a trial that ended without its webhook arriving', function (): void {
    $stripe = new FakeStripeHttpClient([
        'GET /v1/subscriptions/sub_ended' => ['id' => 'sub_ended', 'object' => 'subscription', 'status' => 'active', 'current_period_start' => now()->getTimestamp(), 'current_period_end' => now()->addMonth()->getTimestamp()],
    ]);
    ApiRequestor::setHttpClient($stripe);
    $ended = Subscription::factory()->for($this->workspace)->create(['plan_id' => $this->pro->id, 'gateway_id' => 'sub_ended', 'status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->subHour()]);
    $running = Subscription::factory()->create(['plan_id' => $this->pro->id, 'gateway_id' => 'sub_running', 'status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->addDay()]);

    $this->artisan('billing:sync-ended-trials')->expectsOutputToContain('Synced 1 ended trials.')->assertSuccessful();

    expect($ended->refresh()->status)->toBe(SubscriptionStatus::Active)
        ->and($running->refresh()->status)->toBe(SubscriptionStatus::Trialing)
        ->and($stripe->requests)->toHaveCount(1);
});

it('reads a razorpay refund from the payment when the refund leaves its payment id empty', function (): void {
    $delivery = new WebhookDelivery(PaymentGateway::Razorpay, 'evt_refund', 'refund.processed', [
        'event' => 'refund.processed',
        'payload' => ['refund' => ['entity' => ['payment_id' => null]], 'payment' => ['entity' => ['id' => 'pay_9', 'customer_id' => 'cust_1', 'created_at' => 1_790_000_000]]],
    ]);

    $events = resolve(RazorpayWebhookHandler::class)->events($delivery);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(PaymentReversed::class)
        ->and($events[0]->paymentReference)->toBe('pay_9')
        ->and($events[0]->paidAt?->getTimestamp())->toBe(1_790_000_000);
});
