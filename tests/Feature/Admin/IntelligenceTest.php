<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\AdminRecommendation;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = superAdmin(SuperAdminRole::Finance);
    $this->headers = superAdminHeaders($this->admin);
    $this->paying = Workspace::factory()->create(['name' => 'Paying Co']);
    $this->free = Workspace::factory()->create(['name' => 'Heavy Free User']);
    Subscription::factory()->create(['workspace_id' => $this->paying->id, 'plan_id' => Plan::factory()->create(['slug' => 'team', 'price_monthly' => 3000])->id, 'created_at' => now()->subMonths(2)]);
    ModelUsageDaily::query()->create(['date' => now()->toDateString(), 'workspace_id' => $this->paying->id, 'provider' => 'anthropic', 'model' => 'claude', 'calls' => 10, 'provider_cost_usd' => 4.5]);
    ModelUsageDaily::query()->create(['date' => now()->toDateString(), 'workspace_id' => $this->free->id, 'provider' => 'anthropic', 'model' => 'claude', 'calls' => 90, 'provider_cost_usd' => 12]);
});

it('weighs each customer revenue against what their AI use cost', function (): void {
    $this->getJson('/api/super-admin/v1/intelligence/economics', $this->headers)->assertOk()
        ->assertJsonPath('data.revenue_cents', 3000)->assertJsonPath('data.ai_cost_cents', 1650)->assertJsonPath('data.subsidised_workspaces', 1);

    $this->getJson('/api/super-admin/v1/intelligence/economics/customers', $this->headers)->assertOk()->assertJsonPath('data.0.name', 'Heavy Free User');
    $this->getJson('/api/super-admin/v1/intelligence/risks/margin-at-risk', $this->headers)->assertOk()->assertJsonCount(1, 'data');
});

it('works out recommendations once, and keeps a dismissed one dismissed', function (): void {
    ModelPrice::query()->create(['provider' => 'groq', 'model_id' => 'llama', 'input_per_mtok' => 1, 'output_per_mtok' => 1, 'source' => 'estimate', 'status' => 'unverified']);

    $this->postJson('/api/super-admin/v1/intelligence/recommendations/refresh', [], $this->headers)->assertOk()->assertJsonPath('data.open', 2);
    $id = AdminRecommendation::query()->where('kind', 'price')->value('id');
    $this->patchJson("/api/super-admin/v1/intelligence/recommendations/{$id}", ['status' => 'dismissed'], $this->headers)->assertOk();

    $this->artisan('super-admin:recommend')->assertSuccessful();
    expect(AdminRecommendation::query()->where('status', 'open')->count())->toBe(1);
});

it('forecasts revenue and spend ahead', function (): void {
    $this->getJson('/api/super-admin/v1/intelligence/forecasts/revenue?days=7', $this->headers)->assertOk()->assertJsonCount(7, 'data.projected');
    $this->getJson('/api/super-admin/v1/intelligence/forecasts/spend?days=7', $this->headers)->assertOk()->assertJsonCount(7, 'data.projected');
    $this->getJson('/api/super-admin/v1/intelligence/calls', superAdminHeaders(superAdmin(SuperAdminRole::Support)))->assertOk();
});
