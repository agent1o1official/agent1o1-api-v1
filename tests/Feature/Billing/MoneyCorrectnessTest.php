<?php

declare(strict_types=1);

use App\Actions\Billing\DeductCredits;
use App\Actions\Billing\FulfilOneTimePayment;
use App\Data\Billing\OneTimePayment;
use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\OneTimePurchase;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Auth\User;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\CreditPack;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\CreditPackPurchased;
use App\Services\Billing\Credits\CreditOverage;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Billing\Payments\PaymentManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Fakes\FakeStripeHttpClient;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    Notification::fake();
    $this->stripe = fakePayments([
        'POST /v1/invoices' => ['id' => 'in_1', 'object' => 'invoice'],
        'POST /v1/invoiceitems' => ['id' => 'ii_1', 'object' => 'invoiceitem'],
        'POST /v1/invoices/in_1/finalize' => ['id' => 'in_1', 'object' => 'invoice', 'status' => 'open'],
        'POST /v1/invoices/in_1/pay' => ['id' => 'in_1', 'object' => 'invoice', 'status' => 'paid'],
    ]);
    $this->workspace = Workspace::factory()->create();
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

/** Subscribe the workspace to a plan for the given billing cycle. */
function subscribeForCycle(Workspace $workspace, string $slug = 'starter'): Subscription
{
    return Subscription::factory()->for($workspace)->create([
        'plan_id' => Plan::query()->where('slug', $slug)->value('id'),
        'current_period_starts_at' => now(),
        'current_period_ends_at' => now()->addMonthNoOverflow(),
    ]);
}

/**
 * Build a Stripe subscription event with the given status.
 *
 * @return array<string, mixed>
 */
function subscriptionSnapshot(string $eventId, Subscription $subscription, string $status): array
{
    return ['id' => $eventId, 'type' => 'customer.subscription.updated', 'data' => ['object' => [
        'id' => $subscription->gateway_id,
        'status' => $status,
        'current_period_start' => $subscription->current_period_starts_at?->getTimestamp(),
        'current_period_end' => $subscription->current_period_ends_at?->getTimestamp(),
    ]]];
}

it('keeps spent credits spent through a downgrade and back', function (): void {
    $subscription = subscribeForCycle($this->workspace);
    resolve(DeductCredits::class)->handle($this->workspace, 4000, User::factory()->create());

    $subscription->update(['plan_id' => Plan::query()->where('slug', 'free')->value('id')]);
    resolve(UsagePeriods::class)->sync($this->workspace->fresh());
    $subscription->update(['plan_id' => Plan::query()->where('slug', 'starter')->value('id')]);
    resolve(UsagePeriods::class)->sync($this->workspace->fresh());

    expect(resolve(CreditWallet::class)->balance($this->workspace->fresh()))->toBe(500);
});

it('gives one allowance per cycle when a period opened before the renewal was reported', function (): void {
    $this->travelTo('2027-01-15 12:00:00');
    $subscription = subscribeForCycle($this->workspace);
    resolve(UsagePeriods::class)->current($this->workspace);

    $this->travelTo('2027-02-15 13:00:00');
    resolve(UsagePeriods::class)->current($this->workspace->fresh());
    $subscription->update(['current_period_starts_at' => '2027-02-15 12:00:00', 'current_period_ends_at' => '2027-03-15 12:00:00']);
    $period = resolve(UsagePeriods::class)->sync($this->workspace->fresh());

    expect($period->ends_at->toDateTimeString())->toBe('2027-03-15 12:00:00')
        ->and(CreditGrant::query()->where('usage_period_id', $period->id)->whereNull('revoked_at')->sole()->expires_at?->toDateTimeString())->toBe('2027-03-15 12:00:00')
        ->and(UsagePeriod::query()->where('workspace_id', $this->workspace->id)->count())->toBe(2);
});

it('brings back the debt a refunded pack had paid off', function (): void {
    $this->workspace->forceFill(['credit_debt' => 500])->save();
    $wallet = resolve(CreditWallet::class);
    $grant = $wallet->grant($this->workspace, CreditGrantSource::Topup, 1000);

    $wallet->revoke($grant, 'Payment refunded', spentBecomesDebt: true);

    expect($this->workspace->fresh()?->credit_debt)->toBe(500);
});

it('leaves a purchase with its buyer after a partial refund', function (): void {
    $pack = $this->workspace->creditPacks()->create(['pack_key' => 'small', 'credits_amount' => 1000, 'price_cents' => 900, 'currency' => 'usd']);
    resolve(FulfilOneTimePayment::class)->handle(new OneTimePayment(PaymentGateway::Stripe, OneTimePurchase::CreditPack, $pack->id, 'pi_123', 'cs_123'));

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_1', 'type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_123', 'refunded' => false]]])->assertOk();

    expect($pack->fresh()?->status)->toBe(CreditPackStatus::Active)
        ->and(CreditGrant::query()->where('payment_reference', 'pi_123')->sole()->remaining)->toBe(1000);
});

it('announces a purchase once when the confirmation and the webhook overlap', function (): void {
    $pack = $this->workspace->creditPacks()->create(['pack_key' => 'small', 'credits_amount' => 1000, 'price_cents' => 900, 'currency' => 'usd']);

    // The other request activates the pack after this one has read it as pending.
    $raced = false;
    CreditPack::retrieved(function (CreditPack $retrieved) use (&$raced): void {
        if (! $raced) {
            $raced = true;
            CreditPack::query()->whereKey($retrieved->id)->update(['status' => CreditPackStatus::Active]);
        }
    });

    resolve(FulfilOneTimePayment::class)->handle(new OneTimePayment(PaymentGateway::Razorpay, OneTimePurchase::CreditPack, $pack->id, 'pay_1', 'order_1'));

    Notification::assertNotSentTo($this->workspace->owner, CreditPackPurchased::class);
});

it('ignores a late snapshot from before the first payment', function (): void {
    $subscription = subscribeForCycle($this->workspace);

    $this->postJson('/api/stripe/webhook', subscriptionSnapshot('evt_late', $subscription, 'incomplete'))->assertOk();

    expect($subscription->fresh()?->status)->toBe(SubscriptionStatus::Active);
});

it('does not add a cent of float noise to an overage price', function (): void {
    config()->set('billing.overage.credit_value_usd', 0.01);

    expect(resolve(CreditOverage::class)->priceInCents(7))->toBe(7);
});

it('puts an overage item on its own invoice so a failure leaves nothing pending', function (): void {
    $this->workspace->billingCustomers()->create(['gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_123']);

    resolve(PaymentManager::class)->driver(PaymentGateway::Stripe)->chargeOverage($this->workspace, '1,000 overage credits', 650, 'ref_1');

    expect($this->stripe->requests[0]['url'])->toEndWith('/v1/invoices')
        ->and($this->stripe->requests[1]['params']['invoice'])->toBe('in_1');
});

it('counts an overage charge as paid when only the answer to the payment was lost', function (): void {
    $this->workspace->billingCustomers()->create(['gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_123']);

    ApiRequestor::setHttpClient(new class implements ClientInterface
    {
        /** Answer every call, failing only the payment itself. */
        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            return str_ends_with((string) $absUrl, '/pay')
                ? [(string) json_encode(['error' => ['type' => 'api_error', 'message' => 'Timed out']]), 500, []]
                : [(string) json_encode(['id' => 'in_1', 'object' => 'invoice', 'status' => 'paid']), 200, []];
        }
    });

    expect(resolve(PaymentManager::class)->driver(PaymentGateway::Stripe)->chargeOverage($this->workspace, 'Overage', 650, 'ref_1'))->toBe('in_1');
});

it('reminds again after a cancellation is resumed and made a second time', function (): void {
    $subscription = subscribeForCycle($this->workspace);
    $subscription->forceFill(['ends_at' => now()->addDay(), 'end_reminded_at' => now()])->save();
    ApiRequestor::setHttpClient(new FakeStripeHttpClient([
        "POST /v1/subscriptions/{$subscription->gateway_id}" => ['id' => $subscription->gateway_id, 'object' => 'subscription', 'status' => 'active', 'cancel_at_period_end' => false],
    ]));

    resolve(PaymentManager::class)->driver(PaymentGateway::Stripe)->resume($subscription);

    expect($subscription->fresh()?->end_reminded_at)->toBeNull();
});

it('ignores a late snapshot of an earlier billing cycle', function (): void {
    $subscription = subscribeForCycle($this->workspace);
    $late = subscriptionSnapshot('evt_old_cycle', $subscription, 'past_due');
    $late['data']['object']['current_period_start'] = $subscription->current_period_starts_at?->subMonth()->getTimestamp();

    $this->postJson('/api/stripe/webhook', $late)->assertOk();

    expect($subscription->fresh()?->status)->toBe(SubscriptionStatus::Active);
});
