<?php

declare(strict_types=1);

use App\Actions\Billing\ActivatePlanGrant;
use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    Notification::fake();
});

it('lists the public plans in order with the intervals they offer', function (): void {
    $workspace = Workspace::factory()->create();
    Passport::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing/plans")
        ->assertOk()
        ->assertJsonPath('data.plans.*.slug', ['free', 'starter', 'pro', 'business'])
        ->assertJsonPath('data.plans.0.offered_intervals', [])
        ->assertJsonPath('data.plans.1.offered_intervals', ['monthly', 'quarterly', 'yearly']);
});

it('falls back to the free plan without a subscription', function (): void {
    $workspace = Workspace::factory()->create();
    Passport::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing")
        ->assertOk()
        ->assertJsonPath('data.current_plan.slug', 'free')
        ->assertJsonPath('data.subscription', null)
        ->assertJsonPath('data.limits.members', ['max' => 2, 'used' => 1])
        ->assertJsonPath('data.limits.workflows', ['max' => 3, 'used' => 0]);
});

it('uses the subscribed plan only while the subscription entitles it', function (SubscriptionStatus $status, string $plan): void {
    $workspace = Workspace::factory()->create();
    Subscription::factory()->for($workspace)->create(['plan_id' => Plan::query()->where('slug', 'pro')->value('id'), 'status' => $status]);
    Passport::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing")->assertJsonPath('data.current_plan.slug', $plan);
})->with([
    'active' => [SubscriptionStatus::Active, 'pro'],
    'trialing' => [SubscriptionStatus::Trialing, 'pro'],
    'past due' => [SubscriptionStatus::PastDue, 'free'],
    'canceled' => [SubscriptionStatus::Canceled, 'free'],
]);

it('stops invitations once the plan has no seats left', function (): void {
    $workspace = Workspace::factory()->withMember(User::factory()->create(), Role::Member)->create();
    Passport::actingAs($workspace->owner);

    $this->postJson("/api/v1/workspaces/{$workspace->id}/invitations", ['email' => 'ada@example.com', 'role' => 'viewer'])
        ->assertStatus(402)
        ->assertJsonPath('errors', ['limit' => 'members', 'max' => 2]);
});

it('keeps billing away from people who are not members', function (): void {
    $workspace = Workspace::factory()->create();
    Passport::actingAs(User::factory()->create());

    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing")->assertForbidden();
});

it('expires a granted plan past its end and shrinks the allowance back to the plan left', function (): void {
    $workspace = Workspace::factory()->create();
    $pro = Plan::query()->where('slug', 'pro')->sole();
    $grant = PlanGrant::query()->create(['workspace_id' => $workspace->id, 'plan_id' => $pro->id, 'source' => PlanGrantSource::Manual, 'status' => PlanGrantStatus::Active, 'price_cents' => 0, 'currency' => 'USD', 'granted_at' => now()->subMonth(), 'expires_at' => now()->addMinute()]);
    $kept = PlanGrant::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'plan_id' => $pro->id, 'source' => PlanGrantSource::Manual, 'status' => PlanGrantStatus::Active, 'price_cents' => 0, 'currency' => 'USD', 'granted_at' => now(), 'expires_at' => now()->addMonth()]);
    $period = resolve(UsagePeriods::class)->sync($workspace);
    expect($period->credits_limit)->toBe($pro->credits_monthly);

    $this->travel(2)->minutes();
    $this->artisan('billing:expire-plan-grants')->assertSuccessful();

    expect($grant->fresh()?->status)->toBe(PlanGrantStatus::Expired)
        ->and($kept->fresh()?->status)->toBe(PlanGrantStatus::Active)
        ->and($period->fresh()?->credits_limit)->toBe(Plan::query()->where('slug', 'free')->value('credits_monthly'));
});

it('shrinks the allowance back once a fixed-term plan grant runs out', function (): void {
    $workspace = Workspace::factory()->create();
    $pro = Plan::query()->where('slug', 'pro')->firstOrFail();
    $grant = PlanGrant::query()->create(['workspace_id' => $workspace->id, 'plan_id' => $pro->id, 'source' => PlanGrantSource::Manual, 'status' => PlanGrantStatus::Pending, 'price_cents' => 0, 'currency' => 'USD', 'expires_at' => now()->addHour()]);
    resolve(ActivatePlanGrant::class)->handle($grant);

    expect(resolve(UsagePeriods::class)->current($workspace)->credits_limit)->toBe($pro->credits_monthly);

    $this->travel(2)->hours();
    $this->artisan('billing:expire-plan-grants')->assertSuccessful();
    $this->artisan('billing:expire-plan-grants')->expectsOutputToContain('Expired 0 plan grants.');

    expect($grant->refresh()->status)->toBe(PlanGrantStatus::Expired)
        ->and(resolve(UsagePeriods::class)->current($workspace->refresh())->credits_limit)->not->toBe($pro->credits_monthly);
});

it('keeps the spendable allowance when the plan is resized twice in one period', function (): void {
    $workspace = Workspace::factory()->create();
    $pro = Plan::query()->where('slug', 'pro')->firstOrFail();
    $periods = resolve(UsagePeriods::class);
    $wallet = resolve(CreditWallet::class);

    $pro->update(['credits_monthly' => 100]);
    resolve(ActivatePlanGrant::class)->handle(PlanGrant::query()->create(['workspace_id' => $workspace->id, 'plan_id' => $pro->id, 'source' => PlanGrantSource::Manual, 'status' => PlanGrantStatus::Pending, 'price_cents' => 0, 'currency' => 'USD']));
    $period = $periods->current($workspace);

    DB::transaction(fn () => $wallet->spend(Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail(), 20));

    foreach ([200, 300] as $credits) {
        $pro->update(['credits_monthly' => $credits]);
        $periods->sync(Workspace::query()->findOrFail($workspace->id));
    }

    $active = CreditGrant::query()->where('usage_period_id', $period->id)->whereNull('revoked_at');

    expect($active->count())->toBe(1)
        ->and((int) $active->sum('remaining'))->toBe(280);
});
