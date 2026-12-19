<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Admin\RevenueDailySnapshot;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = superAdmin(SuperAdminRole::Finance);
    $this->headers = superAdminHeaders($this->admin);
    $this->plan = Plan::factory()->create(['slug' => 'growth', 'price_monthly' => 3000, 'price_yearly' => 24000]);
    $this->travelTo(now()->subDays(10));
    Subscription::factory()->create(['plan_id' => $this->plan->id, 'interval' => BillingInterval::Monthly]);
    Subscription::factory()->create(['plan_id' => $this->plan->id, 'interval' => BillingInterval::Yearly]);
    $this->travelBack();
    Subscription::factory()->create(['plan_id' => $this->plan->id, 'status' => SubscriptionStatus::Canceled, 'ends_at' => now()->subDay(), 'created_at' => now()->subDays(40)]);
});

it('works out monthly recurring revenue, movement and plans from subscriptions', function (): void {
    $this->getJson('/api/super-admin/v1/revenue/overview?days=30', $this->headers)->assertOk()
        ->assertJsonPath('data.mrr', 5000)->assertJsonPath('data.arr', 60000)->assertJsonPath('data.paying_subscriptions', 2)
        ->assertJsonPath('data.new_mrr', 5000)->assertJsonPath('data.churned_mrr', 3000);

    $this->getJson('/api/super-admin/v1/revenue/plans', $this->headers)->assertOk()->assertJsonPath('data.0.plan', 'growth')->assertJsonPath('data.0.mrr', 5000);
    $this->getJson('/api/super-admin/v1/revenue/churn?days=30', $this->headers)->assertOk()->assertJsonPath('data.churned_subscriptions', 1);
});

it('records a nightly snapshot that the series then reads', function (): void {
    $this->artisan('super-admin:revenue-snapshot')->assertSuccessful();

    expect(RevenueDailySnapshot::query()->value('mrr_cents'))->toBe(5000);
    $this->getJson('/api/super-admin/v1/revenue/timeseries?days=3', $this->headers)->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.2.mrr', 5000);
});

it('exports the ledger as CSV, audited, and keeps revenue from support', function (): void {
    $response = $this->get('/api/super-admin/v1/revenue/export', $this->headers)->assertOk();

    expect($response->streamedContent())->toContain('subscription_id', 'growth');
    $this->getJson('/api/super-admin/v1/revenue/overview', superAdminHeaders(superAdmin(SuperAdminRole::Support)))->assertForbidden();
});

it('shows growth: funnel, active people, retention and quiet paying workspaces', function (): void {
    $this->getJson('/api/super-admin/v1/growth/funnel', $this->headers)->assertOk()->assertJsonPath('data.steps.signed_up.count', 3);
    $this->getJson('/api/super-admin/v1/growth/active-users', $this->headers)->assertOk()->assertJsonPath('data.monthly', 0);
    $this->getJson('/api/super-admin/v1/growth/retention?weeks=2', $this->headers)->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/super-admin/v1/growth/at-risk', $this->headers)->assertOk()->assertJsonCount(2, 'data');
});

it('shows failing payments, cohorts, lifetime value, credit revenue, activation, sign-in methods and expansion', function (): void {
    Subscription::factory()->create(['plan_id' => $this->plan->id, 'interval' => BillingInterval::Monthly, 'status' => SubscriptionStatus::PastDue]);

    $this->getJson('/api/super-admin/v1/revenue/failed-payments', $this->headers)->assertOk()->assertJsonPath('data.total_at_risk', 3000)->assertJsonCount(1, 'data.subscriptions');
    $this->getJson('/api/super-admin/v1/revenue/cohorts?months=3', $this->headers)->assertOk()->assertJsonCount(3, 'data');
    $this->getJson('/api/super-admin/v1/revenue/ltv', $this->headers)->assertOk()->assertJsonPath('data.0.plan', 'growth')->assertJsonPath('data.0.customers', 4);
    $this->getJson('/api/super-admin/v1/revenue/credits?days=30', $this->headers)->assertOk()->assertJsonPath('data.packs_sold', 0);
    $this->getJson('/api/super-admin/v1/growth/activation?days=30', $this->headers)->assertOk()->assertJsonStructure(['data' => ['signups', 'horizons' => ['24h', '7d', '30d']]]);
    $this->getJson('/api/super-admin/v1/growth/acquisition?days=30', $this->headers)->assertOk()->assertJsonPath('data.0.method', 'email');
    $this->getJson('/api/super-admin/v1/growth/expansion?days=30', $this->headers)->assertOk()->assertJsonPath('data.churned', 3000);
});
