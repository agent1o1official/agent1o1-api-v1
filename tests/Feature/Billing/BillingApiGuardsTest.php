<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Billing\CreditGrantSource;
use App\Models\Billing\CreditGrant;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
});

it('does not show members the super admin note on a credit grant', function (): void {
    resolve(CreditWallet::class)->grant($this->workspace, CreditGrantSource::Admin, 500, ['reason' => 'Super admin boss@example.test: churn risk']);
    Passport::actingAs($this->workspace->owner);

    $this->getJson("/api/v1/workspaces/{$this->workspace->id}/billing")->assertOk()
        ->assertJsonPath('data.credits.grants.0.reason', null)
        ->assertDontSee('boss@example.test');
});

it('takes a long grant reason without overflowing the column', function (): void {
    $admin = superAdmin(SuperAdminRole::Finance);

    $this->postJson("/api/super-admin/v1/billing/workspaces/{$this->workspace->id}/credits/grant", stepUp($admin, ['credits' => 5, 'reason' => str_repeat('a', 400)]), superAdminHeaders($admin))->assertCreated();

    expect(mb_strlen((string) CreditGrant::query()->where('workspace_id', $this->workspace->id)->where('source', CreditGrantSource::Admin)->value('reason')))->toBeLessThanOrEqual(255);
});

it('throttles routes that call a payment gateway', function (): void {
    Passport::actingAs($this->workspace->owner);
    $url = "/api/v1/workspaces/{$this->workspace->id}/billing/subscription/resume";

    foreach (range(1, 20) as $ignored) {
        expect($this->postJson($url)->status())->not->toBe(429);
    }

    $this->postJson($url)->assertTooManyRequests();
});

it('refuses an overage limit the database cannot hold', function (): void {
    Passport::actingAs($this->workspace->owner);

    $this->putJson("/api/v1/workspaces/{$this->workspace->id}/billing/overage", ['enabled' => false, 'limit' => 3_000_000_000])->assertUnprocessable();
});
