<?php

declare(strict_types=1);

use App\Actions\Billing\CancelSubscription;
use App\Actions\Billing\ChangePlan;
use App\Actions\Billing\CheckoutLifetimePlan;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Admin\AdminRefused;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Billing\GatewayRefunds;
use App\Services\Billing\Credits\CreditGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Stripe\ApiRequestor;
use Tests\Fakes\FakeStripeHttpClient;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    Notification::fake();
    $this->stripe = fakePayments([
        'GET /v1/subscriptions/sub_1' => ['id' => 'sub_1', 'object' => 'subscription', 'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item']]]],
        'POST /v1/subscriptions/sub_1' => ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'active', 'pending_update' => ['expires_at' => now()->addHours(23)->getTimestamp()]],
    ]);
    Plan::query()->where('slug', 'pro')->update(['stripe_price_id_monthly' => 'price_pro', 'razorpay_plan_id_monthly' => 'plan_pro']);
    Plan::query()->where('slug', 'business')->update(['stripe_price_id_monthly' => 'price_business', 'razorpay_plan_id_monthly' => 'plan_business']);
    $this->workspace = Workspace::factory()->create();
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

/** Put the workspace on the Pro plan through a gateway. */
function onPro(Workspace $workspace, PaymentGateway $gateway = PaymentGateway::Stripe, string $gatewayId = 'sub_1'): Subscription
{
    return Subscription::factory()->for($workspace)->create(['plan_id' => Plan::query()->where('slug', 'pro')->value('id'), 'gateway' => $gateway, 'gateway_id' => $gatewayId]);
}

it('gives nothing more for a stripe upgrade until it is paid', function (): void {
    $subscription = onPro($this->workspace);

    expect(fn () => resolve(ChangePlan::class)->handle($subscription, Plan::query()->where('slug', 'business')->sole(), BillingInterval::Monthly))
        ->toThrow(BillingRequestRejected::class, 'once it is paid');

    expect($subscription->fresh()?->plan?->slug)->toBe('pro')
        ->and(resolve(CreditGate::class)->available($this->workspace->fresh()))->toBe(15000);
});

it('holds a razorpay upgrade\'s extra credits until the next cycle', function (): void {
    Http::fake(['api.razorpay.com/v1/subscriptions/sub_rzp' => Http::response(['id' => 'sub_rzp', 'status' => 'active', 'plan_id' => 'plan_business'])]);
    $subscription = onPro($this->workspace, PaymentGateway::Razorpay, 'sub_rzp');

    resolve(ChangePlan::class)->handle($subscription, Plan::query()->where('slug', 'business')->sole(), BillingInterval::Monthly);

    expect($subscription->fresh()?->plan?->slug)->toBe('business')
        ->and(resolve(CreditGate::class)->available($this->workspace->fresh()))->toBe(15000);
});

it('cancels every renewing subscription when asked to cancel', function (): void {
    Http::fake(['api.razorpay.com/v1/subscriptions/sub_rzp/cancel' => Http::response(['id' => 'sub_rzp', 'status' => 'active', 'current_end' => now()->addMonth()->getTimestamp()])]);
    ApiRequestor::setHttpClient(new FakeStripeHttpClient([
        'POST /v1/subscriptions/sub_1' => ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'active', 'cancel_at_period_end' => true, 'current_period_end' => now()->addMonth()->getTimestamp()],
    ]));
    onPro($this->workspace);
    onPro($this->workspace, PaymentGateway::Razorpay, 'sub_rzp');

    resolve(CancelSubscription::class)->handle($this->workspace);

    expect(Subscription::query()->whereNull('ends_at')->count())->toBe(0);
});

it('reopens the same razorpay order for a second lifetime checkout', function (): void {
    config()->set('billing.intervals.lifetime', true);
    Plan::query()->where('slug', 'pro')->update(['enabled_intervals' => null]);
    Http::fake([
        'api.razorpay.com/v1/orders' => Http::response(['id' => 'order_1', 'status' => 'created']),
        'api.razorpay.com/v1/orders/order_1' => Http::response(['id' => 'order_1', 'status' => 'created']),
    ]);
    $pro = Plan::query()->where('slug', 'pro')->sole();
    $buyer = User::factory()->create();

    resolve(CheckoutLifetimePlan::class)->handle($this->workspace, $pro, $buyer, PaymentGateway::Razorpay);
    $second = resolve(CheckoutLifetimePlan::class)->handle($this->workspace, $pro, $buyer, PaymentGateway::Razorpay);

    expect($second->reference)->toBe('order_1')
        ->and(PlanGrant::query()->count())->toBe(1);
});

it('stops further razorpay refunds after one was never confirmed', function (): void {
    Http::fake([
        'api.razorpay.com/v1/payments/pay_1/refund' => Http::response([], 500),
        'api.razorpay.com/v1/payments/pay_1' => Http::response(['id' => 'pay_1', 'customer_id' => 'cust_1']),
    ]);
    $this->workspace->billingCustomers()->create(['gateway' => PaymentGateway::Razorpay, 'gateway_customer_id' => 'cust_1']);
    $refunds = resolve(GatewayRefunds::class);

    expect(fn () => $refunds->refund($this->workspace, 'pay_1', null))->toThrow(AdminRefused::class, 'did not confirm')
        ->and(fn () => $refunds->refund($this->workspace, 'pay_1', null))->toThrow(AdminRefused::class, 'never confirmed');
});
