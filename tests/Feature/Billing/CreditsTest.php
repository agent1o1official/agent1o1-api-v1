<?php

declare(strict_types=1);

use App\Actions\Billing\DeductCredits;
use App\Enums\Billing\CreditGrantSource;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Workspaces\WorkspaceSuspended;
use App\Models\Auth\User;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\CreditTransaction;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

beforeEach(fn () => syncSetup('plans'));

/** Charge a workspace for a fresh, made-up piece of work. */
function charge(Workspace $workspace, int $credits): void
{
    resolve(DeductCredits::class)->handle($workspace, $credits, User::factory()->create(), 'Test run');
}

it('starts a free workspace with its monthly allowance', function (): void {
    $workspace = Workspace::factory()->create();
    Passport::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing")
        ->assertJsonPath('data.credits.available', 100)
        ->assertJsonPath('data.credits.grants.0.source', 'free')
        ->assertJsonPath('data.credits.grants.0.expires_at', fn (string $expiresAt): bool => str_starts_with($expiresAt, now()->startOfMonth()->addMonth()->format('Y-m-d')));
});

it('spends credits that expire soonest first and keeps top-ups for last', function (): void {
    $workspace = Workspace::factory()->create();
    $topup = resolve(CreditWallet::class)->grant($workspace, CreditGrantSource::Topup, 500);

    charge($workspace, 130);

    expect($topup->fresh()?->remaining)->toBe(470)
        ->and(resolve(CreditGate::class)->available($workspace))->toBe(470);
});

it('shows how much of the period\'s credits are used, and what it had to spend', function (): void {
    $this->travelTo(now()->startOfMonth()->addDays(10));
    $workspace = Workspace::factory()->create();
    resolve(CreditWallet::class)->grant($workspace, CreditGrantSource::Topup, 500);
    charge($workspace, 130);
    Passport::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing")
        ->assertJsonPath('data.credits.available', 470)
        ->assertJsonPath('data.credits.total', 600)
        ->assertJsonPath('data.usage_period.credits_used', 130)
        ->assertJsonPath('data.usage_period.credits_limit', 100)
        ->assertJsonPath('data.usage_period.ends_at', now()->startOfMonth()->addMonth()->toJSON());
});

it('counts no total for a workspace with unlimited credits', function (): void {
    config()->set('billing.default_plan');
    $workspace = Workspace::factory()->create();
    Passport::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing")
        ->assertOk()
        ->assertJsonPath('data.credits.total', null)
        ->assertJsonPath('data.usage_period.credits_limit', null);
});

it('charges each piece of work once', function (): void {
    $workspace = Workspace::factory()->create();
    $run = User::factory()->create();

    resolve(DeductCredits::class)->handle($workspace, 10, $run);
    resolve(DeductCredits::class)->handle($workspace, 10, $run);

    expect(resolve(CreditGate::class)->available($workspace))->toBe(90);
});

it('turns what no credits cover into debt that the next grant pays off', function (): void {
    $workspace = Workspace::factory()->create();

    charge($workspace, 150);

    expect($workspace->fresh()?->credit_debt)->toBe(50)
        ->and(resolve(CreditGate::class)->available($workspace))->toBe(-50);

    $grant = resolve(CreditWallet::class)->grant($workspace, CreditGrantSource::Topup, 200);

    expect($grant->remaining)->toBe(150)
        ->and($workspace->fresh()?->credit_debt)->toBe(0);
});

it('refuses to start work without enough credits', function (): void {
    $workspace = Workspace::factory()->create();
    charge($workspace, 95);

    resolve(CreditGate::class)->assertCanSpend($workspace, 10);
})->throws(InsufficientCredits::class);

it('refuses to start work in a suspended workspace, whatever its credits', function (): void {
    $workspace = Workspace::factory()->create(['suspended_at' => now()]);

    resolve(CreditGate::class)->assertCanSpend($workspace);
})->throws(WorkspaceSuspended::class, 'This workspace has been suspended.');

it('lets the next period start with a fresh allowance and expires the old one', function (): void {
    $workspace = Workspace::factory()->create();
    charge($workspace, 60);

    $this->travel(1)->month();
    $this->artisan('credits:expire')->assertSuccessful();

    expect(resolve(CreditGate::class)->available($workspace))->toBe(100);
});

it('carries a share of the unused plan credits into the next period, once, however the last one ended', function (string $ended): void {
    $workspace = Workspace::factory()->create();
    $plan = Plan::factory()->create(['credits_monthly' => 1000, 'limits' => ['credit_rollover_percent' => 10]]);
    $subscription = Subscription::factory()->create(['workspace_id' => $workspace->id, 'plan_id' => $plan->id, 'current_period_starts_at' => now(), 'current_period_ends_at' => now()->addMonthNoOverflow()]);
    charge($workspace->fresh(), 400);

    $this->travelTo(now()->addMonthNoOverflow()->addMinute());
    $subscription->update(['current_period_starts_at' => now()->subSecond(), 'current_period_ends_at' => now()->addMonthNoOverflow()]);

    if ($ended === 'expired') {
        resolve(CreditWallet::class)->expireDue();
    }

    resolve(UsagePeriods::class)->sync($workspace->fresh());
    resolve(UsagePeriods::class)->current($workspace->fresh());

    $rollover = CreditGrant::query()->where('source', CreditGrantSource::Rollover)->sole();
    expect($rollover->amount)->toBe(60)
        ->and($rollover->expires_at?->equalTo(resolve(UsagePeriods::class)->current($workspace->fresh())->ends_at))->toBeTrue()
        ->and(resolve(CreditGate::class)->available($workspace->fresh()))->toBe(1060);

    $this->travelTo(now()->addMonthNoOverflow()->addMinute());
    $subscription->update(['current_period_starts_at' => now()->subSecond(), 'current_period_ends_at' => now()->addMonthNoOverflow()]);
    expect(resolve(CreditGate::class)->available($workspace->fresh()))->toBe(1100);
})->with(['with its cycle' => 'naturally', 'after the expiry sweep' => 'expired']);

it('rolls nothing over when a cycle restarts early, since the new allowance still holds what was left', function (): void {
    $workspace = Workspace::factory()->create();
    $plan = Plan::factory()->create(['credits_monthly' => 1000, 'limits' => ['credit_rollover_percent' => 10]]);
    $subscription = Subscription::factory()->create(['workspace_id' => $workspace->id, 'plan_id' => $plan->id, 'current_period_starts_at' => now(), 'current_period_ends_at' => now()->addMonthNoOverflow()]);
    charge($workspace->fresh(), 400);

    $this->travelTo(now()->addDays(10));
    $subscription->update(['current_period_starts_at' => now()->subSecond(), 'current_period_ends_at' => now()->addMonthNoOverflow()]);
    resolve(UsagePeriods::class)->sync($workspace->fresh());

    expect(CreditGrant::query()->where('source', CreditGrantSource::Rollover)->exists())->toBeFalse()
        ->and(resolve(CreditGate::class)->available($workspace->fresh()))->toBe(600);

    $this->travelTo(now()->addMonthNoOverflow()->addMinute());
    $subscription->update(['current_period_starts_at' => now()->subSecond(), 'current_period_ends_at' => now()->addMonthNoOverflow()]);
    expect(resolve(CreditGate::class)->available($workspace->fresh()))->toBe(1060);
});

it('carries nothing over on a plan that does not allow it', function (): void {
    $workspace = Workspace::factory()->create();
    $plan = Plan::factory()->create(['credits_monthly' => 1000]);
    $subscription = Subscription::factory()->create(['workspace_id' => $workspace->id, 'plan_id' => $plan->id, 'current_period_starts_at' => now(), 'current_period_ends_at' => now()->addMonthNoOverflow()]);
    resolve(UsagePeriods::class)->current($workspace->fresh());

    $this->travelTo(now()->addMonthNoOverflow()->addMinute());
    $subscription->update(['current_period_starts_at' => now()->subSecond(), 'current_period_ends_at' => now()->addMonthNoOverflow()]);

    expect(resolve(CreditGate::class)->available($workspace->fresh()))->toBe(1000);
});

it('treats a workspace without a plan as unlimited', function (): void {
    config()->set('billing.default_plan');
    $workspace = Workspace::factory()->create();

    charge($workspace, 1000);

    expect(resolve(CreditGate::class)->available($workspace))->toBeNull()
        ->and($workspace->fresh()?->credit_debt)->toBe(0);
});

it('lists what the credits were spent on', function (): void {
    $workspace = Workspace::factory()->create();
    charge($workspace, 5);
    Passport::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing/credits")
        ->assertOk()
        ->assertJsonPath('data.0.credits', 5)
        ->assertJsonPath('meta.total', 1);
});

it('narrows the charges to one kind of work and the last days', function (): void {
    $workspace = Workspace::factory()->create();

    foreach ([[5, 'page_generation', now()], [7, 'node_run', now()], [9, 'node_run', now()->subDays(10)]] as [$credits, $kind, $at]) {
        charge($workspace, $credits);
        CreditTransaction::query()->where('credits', $credits)->update(['source_type' => $kind, 'created_at' => $at]);
    }

    Passport::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing/credits?source_type=node_run")->assertOk()->assertJsonPath('meta.total', 2);
    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing/credits?source_type=node_run&days=7")->assertOk()
        ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.credits', 7);
});

it('says which credits paid for a charge', function (): void {
    $workspace = Workspace::factory()->create();
    resolve(CreditWallet::class)->grant($workspace, CreditGrantSource::Topup, 500);
    charge($workspace, 130);
    Passport::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/billing/credits")
        ->assertJsonPath('data.0.paid_by', [['source' => 'free', 'credits' => 100], ['source' => 'topup', 'credits' => 30]])
        ->assertJsonPath('data.0.overage_credits', 0);
});

it('suggests the next plan up when a workspace runs out of credits', function (): void {
    $workspace = Workspace::factory()->create();
    $current = $workspace->currentPlan();
    $next = Plan::query()->where('is_active', true)->where('is_public', true)->where('tier', '>', $current->tier ?? 0)->where('credits_monthly', '>', (int) $current?->getAttribute('credits_monthly'))->orderBy('tier')->orderBy('price_monthly')->firstOrFail();

    try {
        resolve(CreditGate::class)->assertCanSpend($workspace, 100_000_000);
        $this->fail('Expected the gate to refuse.');
    } catch (InsufficientCredits $exception) {
        expect($exception->errors()['upgrade'])->toMatchArray(['plan_id' => $next->id, 'slug' => $next->getAttribute('slug')]);
    }

    Plan::query()->whereKeyNot($current?->id)->update(['is_public' => false]);
    expect(fn () => resolve(CreditGate::class)->assertCanSpend($workspace, 100_000_000))->toThrow(function (InsufficientCredits $exception): void {
        expect($exception->upgrade)->toBeNull();
    });
});
