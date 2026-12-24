<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanGrantStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\PlanPriceHistory;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->headers = superAdminHeaders(superAdmin(SuperAdminRole::Finance));
    $this->plan = Plan::factory()->create(['slug' => 'growth', 'price_monthly' => 3900, 'stripe_price_id_monthly' => 'price_new']);
});

it('values a subscriber still on a replaced price at what they pay', function (): void {
    PlanPriceHistory::query()->create(['plan_id' => $this->plan->id, 'gateway' => PaymentGateway::Stripe, 'interval' => BillingInterval::Monthly, 'price_id' => 'price_old', 'amount_cents' => 2900, 'retired_at' => now()]);
    Subscription::factory()->create(['plan_id' => $this->plan->id, 'gateway_price' => 'price_old']);
    Subscription::factory()->create(['plan_id' => $this->plan->id, 'gateway_price' => 'price_new']);

    $this->getJson('/api/super-admin/v1/revenue/overview', $this->headers)->assertOk()->assertJsonPath('data.mrr', 6800);
});

it('keeps reporting after a paying workspace is deleted', function (): void {
    $workspace = Workspace::factory()->create(['name' => 'Gone Ltd']);
    Subscription::factory()->create(['plan_id' => $this->plan->id, 'workspace_id' => $workspace->id, 'status' => SubscriptionStatus::Canceled, 'created_at' => now()->subDays(40), 'ends_at' => now()->subDay()]);
    $workspace->delete();

    $this->getJson('/api/super-admin/v1/revenue/overview', $this->headers)->assertOk()->assertJsonPath('data.churned_mrr', 3900);
    $this->getJson("/api/super-admin/v1/pricing/plans/{$this->plan->id}/subscribers", $this->headers)->assertOk()->assertJsonPath('data.data.0.workspace.name', 'Gone Ltd');
});

it('leaves a refunded lifetime plan out of one-time revenue', function (): void {
    foreach ([PlanGrantStatus::Active, PlanGrantStatus::Revoked] as $status) {
        PlanGrant::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'plan_id' => $this->plan->id, 'source' => 'lifetime_purchase', 'status' => $status, 'price_cents' => 9900, 'currency' => 'usd', 'granted_at' => now()->subHour()]);
    }

    $this->getJson('/api/super-admin/v1/revenue/one-time', $this->headers)->assertOk()->assertJsonPath('data.lifetime_plans', 9900);
});

it('measures churn against the subscriptions paying when the window began', function (): void {
    Subscription::factory()->create(['plan_id' => $this->plan->id, 'created_at' => now()->subDays(60)]);
    Subscription::factory()->count(2)->create(['plan_id' => $this->plan->id, 'status' => SubscriptionStatus::Canceled, 'created_at' => now()->subDays(10), 'ends_at' => now()->subDay()]);

    $this->getJson('/api/super-admin/v1/revenue/churn?days=30', $this->headers)->assertOk()
        ->assertJsonPath('data.churned_subscriptions', 2)->assertJsonPath('data.rate', 0);
});

it('dates a failing payment from when it first failed', function (): void {
    $subscription = Subscription::factory()->create(['plan_id' => $this->plan->id, 'status' => SubscriptionStatus::PastDue]);
    $subscription->forceFill(['dunning_started_at' => now()->subDays(6)])->save();

    $this->getJson('/api/super-admin/v1/revenue/failed-payments', $this->headers)->assertOk()->assertJsonPath('data.subscriptions.0.days_overdue', 6);
});

it('stops a workspace name running as a spreadsheet formula in the export', function (): void {
    $workspace = Workspace::factory()->create(['name' => '=HYPERLINK("https://evil.test")']);
    Subscription::factory()->create(['plan_id' => $this->plan->id, 'workspace_id' => $workspace->id]);

    expect($this->get('/api/super-admin/v1/revenue/export', $this->headers)->assertOk()->streamedContent())->toContain("'=HYPERLINK");
});
