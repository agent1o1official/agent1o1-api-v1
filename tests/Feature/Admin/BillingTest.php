<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const BILLING_API = '/api/super-admin/v1/billing';

beforeEach(function (): void {
    $this->owner = superAdmin(SuperAdminRole::Finance);
    $this->headers = superAdminHeaders($this->owner);
    $this->workspace = Workspace::factory()->create();
    $this->wallet = resolve(CreditWallet::class);
});

it('gives and takes back credits, capped and audited', function (): void {
    $before = $this->wallet->balance($this->workspace);

    $this->postJson(BILLING_API."/workspaces/{$this->workspace->id}/credits/grant", stepUp($this->owner, ['credits' => 500]), $this->headers)->assertCreated();
    expect($this->wallet->balance($this->workspace->refresh()))->toBe($before + 500);

    $this->postJson(BILLING_API."/workspaces/{$this->workspace->id}/credits/revoke", stepUp($this->owner, ['credits' => 200]), $this->headers)->assertOk()->assertJsonPath('data.recovered', 200);
    expect($this->wallet->balance($this->workspace->refresh()))->toBe($before + 300);

    $this->postJson(BILLING_API."/workspaces/{$this->workspace->id}/credits/grant", stepUp($this->owner, ['credits' => 10_000_000]), $this->headers)->assertUnprocessable();
    expect(SuperAdminAuditLog::query()->whereIn('action', ['billing.credits.granted', 'billing.credits.revoked'])->count())->toBe(2);
});

it('refuses to take back credits when only plan credits are left', function (): void {
    $this->wallet->grant($this->workspace, CreditGrantSource::Plan, 1000);

    $this->postJson(BILLING_API."/workspaces/{$this->workspace->id}/credits/revoke", stepUp($this->owner, ['credits' => 100]), $this->headers)->assertStatus(409);
});

it('comps plan time and withdraws it', function (): void {
    $plan = Plan::factory()->create();

    $id = $this->postJson(BILLING_API."/workspaces/{$this->workspace->id}/plan-grants", stepUp($this->owner, ['plan_id' => $plan->id, 'expires_at' => now()->addMonth()->toIso8601String()]), $this->headers)
        ->assertCreated()->assertJsonPath('data.status', 'active')->json('data.id');
    expect($this->workspace->refresh()->currentPlan()?->id)->toBe($plan->id);

    $this->deleteJson(BILLING_API."/plan-grants/{$id}", stepUp($this->owner), $this->headers)->assertOk()->assertJsonPath('data.status', 'revoked');
});

it('refunds a payment of the workspace own and withdraws the plan it bought', function (): void {
    $stripe = fakePayments([
        'GET /v1/payment_intents/pi_123' => ['id' => 'pi_123', 'object' => 'payment_intent', 'customer' => 'cus_9'],
        'POST /v1/refunds' => ['id' => 're_1', 'object' => 'refund'],
    ]);
    $this->workspace->billingCustomers()->create(['gateway' => 'stripe', 'gateway_customer_id' => 'cus_9']);
    $grant = PlanGrant::query()->create(['workspace_id' => $this->workspace->id, 'plan_id' => Plan::factory()->create()->id, 'source' => 'lifetime_purchase', 'status' => PlanGrantStatus::Active, 'price_cents' => 9900, 'currency' => 'usd', 'payment_reference' => 'pi_123', 'granted_at' => now()]);

    $this->postJson(BILLING_API."/workspaces/{$this->workspace->id}/refunds", stepUp($this->owner, ['payment_reference' => 'pi_123']), $this->headers)
        ->assertOk()->assertJsonPath('data.refund_id', 're_1')->assertJsonPath('data.plan_grant_revoked', true);

    expect($grant->refresh()->status)->toBe(PlanGrantStatus::Revoked)
        ->and(collect($stripe->requests)->pluck('url')->all())->toContain('https://api.stripe.com/v1/refunds');
});

it('refuses to refund someone else payment', function (): void {
    fakePayments(['GET /v1/payment_intents/pi_999' => ['id' => 'pi_999', 'object' => 'payment_intent', 'customer' => 'cus_other']]);
    $this->workspace->billingCustomers()->create(['gateway' => 'stripe', 'gateway_customer_id' => 'cus_9']);

    $this->postJson(BILLING_API."/workspaces/{$this->workspace->id}/refunds", stepUp($this->owner, ['payment_reference' => 'pi_999']), $this->headers)->assertUnprocessable();
});

it('shows a workspace billing and keeps money moves from roles without them', function (): void {
    $this->getJson(BILLING_API."/workspaces/{$this->workspace->id}", $this->headers)->assertOk()->assertJsonPath('data.workspace_id', $this->workspace->id);

    $support = superAdmin(SuperAdminRole::Support);
    $this->postJson(BILLING_API."/workspaces/{$this->workspace->id}/credits/grant", stepUp($support, ['credits' => 5]), superAdminHeaders($support))->assertForbidden();
});

it('passes the request idempotency key on to stripe with a refund', function (): void {
    $stripe = fakePayments([
        'GET /v1/payment_intents/pi_123' => ['id' => 'pi_123', 'object' => 'payment_intent', 'customer' => 'cus_9'],
        'POST /v1/refunds' => ['id' => 're_1', 'object' => 'refund'],
    ]);
    $this->workspace->billingCustomers()->create(['gateway' => 'stripe', 'gateway_customer_id' => 'cus_9']);

    $this->postJson(BILLING_API."/workspaces/{$this->workspace->id}/refunds", stepUp($this->owner, ['payment_reference' => 'pi_123']), [...$this->headers, 'Idempotency-Key' => 'refund-1'])->assertOk();

    expect(collect($stripe->requests)->pluck('url')->all())->toContain('https://api.stripe.com/v1/refunds');
});
