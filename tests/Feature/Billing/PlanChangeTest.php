<?php

declare(strict_types=1);

use App\Enums\Billing\PaymentGateway;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditGate;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Stripe\ApiRequestor;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(PlanSeeder::class);
    $this->stripe = fakePayments([
        'GET /v1/subscriptions/sub_123' => ['id' => 'sub_123', 'object' => 'subscription', 'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item']]]],
        'POST /v1/subscriptions/sub_123' => [
            'id' => 'sub_123', 'object' => 'subscription', 'status' => 'active', 'customer' => 'cus_123',
            'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'price' => ['id' => 'price_business_monthly']]]],
        ],
        'POST /v1/invoices/create_preview' => ['object' => 'invoice', 'total' => 20000, 'subtotal' => 20000, 'amount_due' => 20000, 'currency' => 'usd', 'created' => now()->getTimestamp(), 'lines' => ['object' => 'list', 'data' => []]],
        'GET /v1/invoices' => ['object' => 'list', 'has_more' => true, 'data' => [
            ['id' => 'in_2', 'object' => 'invoice', 'status' => 'paid', 'total' => 9900, 'subtotal' => 9900, 'amount_due' => 0, 'currency' => 'usd', 'created' => now()->getTimestamp(), 'lines' => ['object' => 'list', 'data' => []]],
        ]],
    ]);
    Plan::query()->where('slug', 'pro')->update(['stripe_price_id_monthly' => 'price_pro_monthly', 'razorpay_plan_id_monthly' => 'plan_pro']);
    Plan::query()->where('slug', 'business')->update(['stripe_price_id_monthly' => 'price_business_monthly', 'razorpay_plan_id_monthly' => 'plan_business']);

    $this->workspace = Workspace::factory()->create();
    $this->workspace->billingCustomers()->create(['gateway' => PaymentGateway::Stripe, 'gateway_customer_id' => 'cus_123']);
    $this->subscription = Subscription::factory()->for($this->workspace)->create(['plan_id' => Plan::query()->where('slug', 'pro')->value('id'), 'gateway_id' => 'sub_123']);
    $this->business = Plan::query()->where('slug', 'business')->sole();
    Passport::actingAs($this->workspace->owner);
});

afterEach(fn () => ApiRequestor::setHttpClient(null));

it('previews the prorated invoice of a plan change', function (): void {
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/preview?plan_id={$this->business->id}&interval=monthly")
        ->assertOk()
        ->assertJsonPath('data.invoice.total', 20000);
});

it('changes the plan of a live subscription in place and resizes the credits', function (): void {
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->business->id, 'interval' => 'monthly'])
        ->assertOk()
        ->assertJsonPath('message', 'Plan changed.')
        ->assertJsonPath('data.subscription.plan.slug', 'business');

    expect($this->subscription->fresh()?->plan_id)->toBe($this->business->id)
        ->and(resolve(CreditGate::class)->available($this->workspace))->toBe(46000);
});

it('keeps a plan change on the gateway that bills the workspace', function (): void {
    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->business->id, 'interval' => 'monthly', 'gateway' => 'razorpay'])
        ->assertUnprocessable();
});

it('changes a razorpay plan through razorpay', function (): void {
    $this->subscription->update(['gateway' => PaymentGateway::Razorpay, 'gateway_id' => 'sub_rzp']);
    Http::fake(['api.razorpay.com/v1/subscriptions/sub_rzp' => Http::response(['id' => 'sub_rzp', 'status' => 'active', 'plan_id' => 'plan_business'])]);

    $this->postJson("/api/v1/workspaces/{$this->workspace->id}/billing/subscription/checkout", ['plan_id' => $this->business->id, 'interval' => 'monthly'])
        ->assertOk();

    Http::assertSent(fn ($request): bool => $request->method() === 'PATCH' && $request['plan_id'] === 'plan_business');
});

it('lists invoices with a cursor for the next page', function (): void {
    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing/invoices?per_page=1")
        ->assertOk()
        ->assertJsonPath('data.invoices.0.id', 'in_2')
        ->assertJsonPath('data.next_cursor', 'in_2');
});
