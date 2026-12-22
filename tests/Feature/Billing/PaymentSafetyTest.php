<?php

declare(strict_types=1);

use App\Actions\Billing\FulfilOneTimePayment;
use App\Actions\Billing\OpenBillingPortal;
use App\Data\Billing\OneTimePayment;
use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\OneTimePurchase;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\CreditPack;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\ProcessedWebhookEvent;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Billing\GatewayRefunds;
use App\Services\Billing\Payments\Stripe\StripeCustomers;
use App\Services\Billing\Payments\Stripe\StripeGateway;
use App\Services\Billing\Referrals\ReferralCodes;
use App\Services\Billing\Referrals\Referrals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    fakePayments();
    Notification::fake();
    $this->workspace = Workspace::factory()->create();
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

/**
 * Answer Stripe calls with a status each, and keep the headers and parameters sent.
 *
 * @param  array<string, array{int, array<string, mixed>}>  $responses
 */
function scriptedStripe(array $responses): ClientInterface
{
    $client = new class($responses) implements ClientInterface
    {
        /** @var list<array{key: string, headers: array<array-key, mixed>, params: array<string, mixed>}> */
        public array $requests = [];

        /** @param  array<string, array{int, array<string, mixed>}>  $responses */
        public function __construct(private array $responses) {}

        public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
        {
            $key = strtoupper((string) $method).' '.parse_url((string) $absUrl, PHP_URL_PATH);
            $this->requests[] = ['key' => $key, 'headers' => $headers, 'params' => $params];
            [$status, $body] = $this->responses[$key] ?? throw new RuntimeException("Unexpected Stripe call: {$key}");

            return [(string) json_encode($body), $status, []];
        }
    };

    ApiRequestor::setHttpClient($client);

    return $client;
}

/** Make a credit pack still waiting for its payment. */
function pendingStripePack(Workspace $workspace): CreditPack
{
    return $workspace->creditPacks()->create(['pack_key' => 'small', 'credits_amount' => 1000, 'price_cents' => 900, 'currency' => 'usd', 'gateway' => PaymentGateway::Stripe]);
}

it('asks the gateway to send a webhook again while another request is still handling it', function (): void {
    $event = ['id' => 'evt_busy', 'type' => 'customer.created', 'data' => ['object' => []]];
    $claim = ProcessedWebhookEvent::query()->create(['gateway' => PaymentGateway::Stripe, 'event_id' => 'evt_busy', 'type' => 'customer.created', 'processed_at' => now()]);

    $this->postJson('/api/stripe/webhook', $event)->assertConflict();

    // The other request failed and let its claim go.
    $claim->delete();
    $this->postJson('/api/stripe/webhook', $event)->assertOk()->assertSeeText('Webhook handled.');
    $this->postJson('/api/stripe/webhook', $event)->assertSeeText('Webhook already processed.');
});

it('remembers a webhook only once it was handled, so one cut short is handled again', function (): void {
    $pack = pendingStripePack($this->workspace);
    $completedWhileHandling = null;
    CreditPack::updating(function () use (&$completedWhileHandling): void {
        $completedWhileHandling ??= ProcessedWebhookEvent::query()->whereNotNull('completed_at')->exists();
    });

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => [
        'id' => 'cs_1', 'payment_status' => 'paid', 'payment_intent' => 'pi_1',
        'metadata' => ['type' => 'credit_pack', 'purchase_id' => $pack->id],
    ]]])->assertOk();

    expect($completedWhileHandling)->toBeFalse()
        ->and(ProcessedWebhookEvent::query()->whereNotNull('completed_at')->count())->toBe(1);
});

it('does not turn a plan back on when it was revoked while its confirmation waited', function (): void {
    $grant = PlanGrant::query()->create(['workspace_id' => $this->workspace->id, 'plan_id' => Plan::query()->where('slug', 'pro')->value('id'), 'source' => PlanGrantSource::LifetimePurchase, 'price_cents' => 9900, 'currency' => 'usd']);
    $revoked = false;
    PlanGrant::retrieved(function (PlanGrant $retrieved) use (&$revoked): void {
        if (! $revoked) {
            $revoked = true;
            DB::table('plan_grants')->where('id', $retrieved->id)->update(['status' => PlanGrantStatus::Revoked->value]);
        }
    });

    resolve(FulfilOneTimePayment::class)->handle(new OneTimePayment(PaymentGateway::Stripe, OneTimePurchase::PlanGrant, $grant->id, 'pi_1', 'cs_1'));

    expect($grant->refresh()->status)->toBe(PlanGrantStatus::Revoked);
});

it('fulfils a purchase whose gateway customer is already on file for another workspace', function (): void {
    BillingCustomer::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'gateway' => PaymentGateway::Razorpay, 'gateway_customer_id' => 'cust_shared']);
    $pack = pendingStripePack($this->workspace);

    resolve(FulfilOneTimePayment::class)->handle(new OneTimePayment(PaymentGateway::Razorpay, OneTimePurchase::CreditPack, $pack->id, 'pay_1', 'order_1', 'cust_shared'));

    expect($pack->refresh()->status)->toBe(CreditPackStatus::Active);
});

it('marks a referral refunded unless a recent purchase could be what was refunded', function (int $daysSinceCheckout, bool $marked): void {
    ReferralProgram::query()->create(['name' => 'Give and get', 'is_active' => true, 'hold_days' => 14]);
    $code = resolve(ReferralCodes::class)->for($this->workspace->owner->refresh())->refresh();
    $paying = Workspace::factory()->create();
    $referral = resolve(Referrals::class)->claim($paying->owner->refresh(), $code->code);
    BillingCustomer::query()->create(['workspace_id' => $paying->id, 'gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_referred']);
    pendingStripePack($paying);
    $this->travel($daysSinceCheckout)->days();

    $this->postJson('/api/stripe/webhook', ['id' => 'evt_1', 'type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_sub', 'customer' => 'cus_referred']]])->assertOk();

    expect($referral->refresh()->refunded_at !== null)->toBe($marked);
})->with([
    'an abandoned checkout' => [11, true],
    'a checkout just opened' => [0, false],
]);

it('opens the stripe portal when the only razorpay subscription is an abandoned checkout', function (): void {
    Subscription::factory()->for($this->workspace)->create(['gateway' => PaymentGateway::Razorpay, 'status' => SubscriptionStatus::Incomplete]);
    $this->workspace->billingCustomers()->create(['gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_1']);
    scriptedStripe(['POST /v1/billing_portal/sessions' => [200, ['id' => 'bps_1', 'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.com/p']]]);

    expect(resolve(OpenBillingPortal::class)->handle($this->workspace))->toBe('https://billing.stripe.com/p');
});

it('does not replay the idempotency key of a stripe customer that was deleted', function (): void {
    $this->workspace->billingCustomers()->create(['gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_old']);
    $this->postJson('/api/stripe/webhook', ['id' => 'evt_1', 'type' => 'customer.deleted', 'data' => ['object' => ['id' => 'cus_old']]])->assertOk();
    $stripe = scriptedStripe(['POST /v1/customers' => [200, ['id' => 'cus_new', 'object' => 'customer']]]);

    expect(resolve(StripeCustomers::class)->createOrGet($this->workspace))->toBe('cus_new')
        ->and($stripe->requests[0]['headers'])->toContain("Idempotency-Key: workspace-customer:{$this->workspace->id}:after:cus_old");
});

it('replaces a razorpay checkout that razorpay has already closed', function (): void {
    Plan::query()->where('slug', 'pro')->update(['razorpay_plan_id_monthly' => 'plan_pro_monthly']);
    $pro = Plan::query()->where('slug', 'pro')->sole();
    $dead = Subscription::factory()->for($this->workspace)->create(['plan_id' => $pro->id, 'gateway' => PaymentGateway::Razorpay, 'gateway_id' => 'sub_dead', 'gateway_price' => 'plan_pro_monthly', 'status' => SubscriptionStatus::Incomplete]);
    Http::fake([
        'api.razorpay.com/v1/subscriptions/sub_dead' => Http::response(['id' => 'sub_dead', 'status' => 'expired']),
        'api.razorpay.com/v1/subscriptions' => Http::response(['id' => 'sub_new', 'plan_id' => 'plan_pro_monthly', 'status' => 'created']),
    ]);
    Passport::actingAs($this->workspace->owner);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $pro->id, 'interval' => 'monthly', 'gateway' => 'razorpay'])
        ->assertOk()
        ->assertJsonPath('data.checkout.options.subscription_id', 'sub_new');

    expect($dead->refresh()->status)->toBe(SubscriptionStatus::IncompleteExpired);
    Http::assertNotSent(fn ($request): bool => str_ends_with((string) $request->url(), '/sub_dead/cancel'));
});

it('keeps an overage charge that went through although its answer was lost, billing only its own item', function (): void {
    $this->workspace->billingCustomers()->create(['gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_1']);
    $stripe = scriptedStripe([
        'POST /v1/invoices' => [200, ['id' => 'in_1', 'object' => 'invoice']],
        'POST /v1/invoiceitems' => [200, ['id' => 'ii_1', 'object' => 'invoiceitem']],
        'POST /v1/invoices/in_1/finalize' => [200, ['id' => 'in_1', 'object' => 'invoice', 'status' => 'open']],
        'POST /v1/invoices/in_1/pay' => [500, ['error' => ['type' => 'api_error', 'message' => 'Lost.']]],
        'GET /v1/invoices/in_1' => [200, ['id' => 'in_1', 'object' => 'invoice', 'status' => 'paid']],
    ]);

    expect(resolve(StripeGateway::class)->chargeOverage($this->workspace, 'Overage', 500, 'overage_1'))->toBe('in_1')
        ->and($stripe->requests[0]['params']['pending_invoice_items_behavior'])->toBe('exclude')
        ->and($stripe->requests[1]['params']['invoice'])->toBe('in_1');
});

it('says why stripe refused a refund instead of calling the payment unknown', function (): void {
    $this->workspace->billingCustomers()->create(['gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_1']);
    scriptedStripe([
        'GET /v1/payment_intents/pi_1' => [200, ['id' => 'pi_1', 'object' => 'payment_intent', 'customer' => 'cus_1']],
        'POST /v1/refunds' => [400, ['error' => ['type' => 'invalid_request_error', 'message' => 'Charge has already been refunded.']]],
    ]);

    expect(fn () => resolve(GatewayRefunds::class)->refund($this->workspace, 'pi_1', null))
        ->toThrow(AdminRefused::class, 'Stripe refused the refund: Charge has already been refunded.');
});

it('does not cancel a razorpay checkout the customer already authorised', function (): void {
    Plan::query()->where('slug', 'pro')->update(['razorpay_plan_id_monthly' => 'plan_pro_monthly']);
    $pro = Plan::query()->where('slug', 'pro')->sole();
    $paid = Subscription::factory()->for($this->workspace)->create(['plan_id' => $pro->id, 'gateway' => PaymentGateway::Razorpay, 'gateway_id' => 'sub_paid', 'gateway_price' => 'plan_old', 'status' => SubscriptionStatus::Incomplete]);
    Http::fake(['api.razorpay.com/v1/subscriptions/sub_paid' => Http::response(['id' => 'sub_paid', 'status' => 'active'])]);
    Passport::actingAs($this->workspace->owner);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $pro->id, 'interval' => 'monthly', 'gateway' => 'razorpay'])
        ->assertConflict();

    expect($paid->refresh()->status)->toBe(SubscriptionStatus::Incomplete);
    Http::assertNotSent(fn ($request): bool => str_ends_with((string) $request->url(), '/cancel'));
});
