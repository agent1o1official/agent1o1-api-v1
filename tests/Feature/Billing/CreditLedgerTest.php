<?php

declare(strict_types=1);

use App\Actions\Billing\ActivateCreditPack;
use App\Actions\Billing\DeductCredits;
use App\Actions\Billing\NotifyCreditUsage;
use App\Enums\Billing\CreditGrantSource;
use App\Enums\Billing\CreditPackStatus;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Auth\User;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\CreditHold;
use App\Models\Billing\CreditPack;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Billing\UsagePeriod;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\CreditPackPurchased;
use App\Notifications\Billing\CreditsRunningLow;
use App\Notifications\Billing\OutOfCredits;
use App\Services\Ai\Usage\CreditMeter;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Billing\Credits\CreditOverage;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    syncSetup('plans');
    Notification::fake();
});

/** Charge a workspace for a new made-up piece of work. */
function deduct(Workspace $workspace, int $credits): void
{
    resolve(DeductCredits::class)->handle($workspace, $credits, User::factory()->create());
}

/** Subscribe a new workspace to a plan for the given billing cycle. */
function subscribed(string $plan, string $startsAt, string $endsAt): Workspace
{
    $workspace = Workspace::factory()->create();
    Subscription::factory()->for($workspace)->create([
        'plan_id' => Plan::query()->where('slug', $plan)->value('id'),
        'current_period_starts_at' => CarbonImmutable::parse($startsAt),
        'current_period_ends_at' => CarbonImmutable::parse($endsAt),
    ]);

    return $workspace;
}

/** Make a pack of 500 credits waiting for its payment. */
function pendingPack(Workspace $workspace): CreditPack
{
    return CreditPack::query()->create(['workspace_id' => $workspace->id, 'purchased_by' => $workspace->owner_id, 'pack_key' => 'small', 'credits_amount' => 500, 'price_cents' => 500, 'currency' => 'usd']);
}

it('remembers what was spent through a downgrade below it and back', function (): void {
    $workspace = Workspace::factory()->create();
    $periods = resolve(UsagePeriods::class);
    $plan = $workspace->currentPlan();
    deduct($workspace, 80);

    $plan?->update(['credits_monthly' => 50]);
    $periods->sync($workspace->fresh() ?? $workspace);
    $plan?->update(['credits_monthly' => 100]);
    $periods->sync($workspace->fresh() ?? $workspace);

    expect(resolve(CreditGate::class)->available($workspace))->toBe(20);
});

it('does not open a second allowance in the last days of a cycle anchored late in the month', function (string $startsAt, string $endsAt, string $first, string $later, string $periodEndsAt): void {
    $this->travelTo(CarbonImmutable::parse($first));
    $workspace = subscribed('starter', $startsAt, $endsAt);
    $periods = resolve(UsagePeriods::class);
    $period = $periods->current($workspace);

    $this->travelTo(CarbonImmutable::parse($later));

    expect($periods->current($workspace)->id)->toBe($period->id)
        ->and($period->ends_at->toDateString())->toBe($periodEndsAt);
})->with([
    'monthly from the 28th to the 31st' => ['2027-02-28', '2027-03-31', '2027-03-01', '2027-03-29', '2027-03-31'],
    'quarterly from the 31st' => ['2027-01-31', '2027-04-30', '2027-03-01', '2027-03-29', '2027-03-31'],
]);

it('stretches a period opened before the renewal was reported to the new cycle end', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-10'));
    $workspace = subscribed('starter', '2027-02-15', '2027-03-15');
    $periods = resolve(UsagePeriods::class);
    $periods->current($workspace);
    $this->travelTo(CarbonImmutable::parse('2027-03-16'));
    $period = $periods->current($workspace);

    Subscription::query()->update(['current_period_starts_at' => CarbonImmutable::parse('2027-03-15'), 'current_period_ends_at' => CarbonImmutable::parse('2027-04-15')]);
    $synced = $periods->sync($workspace->fresh() ?? $workspace);

    expect($synced->id)->toBe($period->id)
        ->and($synced->ends_at->toDateString())->toBe('2027-04-15')
        ->and(CreditGrant::query()->where('usage_period_id', $period->id)->whereNull('revoked_at')->sole()->expires_at?->toDateString())->toBe('2027-04-15');
});

it('never leaves a period without its allowance when granting it fails', function (): void {
    $workspace = Workspace::factory()->create();
    $failed = false;
    CreditGrant::creating(function () use (&$failed): void {
        if (! $failed) {
            $failed = true;

            throw new RuntimeException('Broken');
        }
    });

    expect(fn () => resolve(UsagePeriods::class)->current($workspace))->toThrow(RuntimeException::class)
        ->and(UsagePeriod::query()->count())->toBe(0)
        ->and(resolve(CreditGate::class)->available($workspace))->toBe(100);
});

it('charges the period that is current once the workspace is locked', function (): void {
    $workspace = Workspace::factory()->create();
    $old = resolve(UsagePeriods::class)->current($workspace);
    $closed = false;
    Workspace::retrieved(function () use (&$closed, $old): void {
        if (! $closed) {
            $closed = true;
            DB::table('usage_periods')->where('id', $old->id)->update(['ends_at' => now()->subSecond()]);
        }
    });

    deduct($workspace, 10);

    expect($old->fresh()?->credits_used)->toBe(0)
        ->and(UsagePeriod::query()->whereKeyNot($old->id)->sole()->credits_used)->toBe(10);
});

it('brings back the debt a refunded grant had paid off', function (): void {
    $workspace = Workspace::factory()->create();
    deduct($workspace, 150);
    $wallet = resolve(CreditWallet::class);
    $grant = $wallet->grant($workspace, CreditGrantSource::Topup, 200);

    $wallet->revoke($grant, 'Refunded', spentBecomesDebt: true);

    expect($workspace->fresh()?->credit_debt)->toBe(50);
});

it('counts credits held for other work against the overage room', function (): void {
    $workspace = subscribed('starter', now()->startOfMonth()->toIso8601String(), now()->startOfMonth()->addMonth()->toIso8601String());
    $workspace->forceFill(['credit_overage_enabled' => true, 'credit_overage_limit' => 100])->save();
    deduct($workspace, 4500);
    CreditHold::query()->create(['workspace_id' => $workspace->id, 'credits' => 60, 'expires_at' => now()->addMinutes(30)]);
    $gate = resolve(CreditGate::class);

    $gate->assertCanSpend($workspace, 40);

    expect(fn () => $gate->assertCanSpend($workspace, 41))->toThrow(InsufficientCredits::class);
});

it('adds a paid pack once, however many confirmations hold a stale copy', function (): void {
    $workspace = Workspace::factory()->create();
    $pack = pendingPack($workspace);
    $stale = CreditPack::query()->findOrFail($pack->id);

    resolve(ActivateCreditPack::class)->handle($pack);
    resolve(ActivateCreditPack::class)->handle($stale);

    Notification::assertSentToTimes($workspace->owner, CreditPackPurchased::class, 1);
    expect(CreditGrant::query()->where('source', CreditGrantSource::Topup)->count())->toBe(1);
});

it('adds nothing for a pack refunded before it was activated', function (): void {
    $workspace = Workspace::factory()->create();
    $pack = pendingPack($workspace);
    CreditPack::query()->whereKey($pack->id)->update(['status' => CreditPackStatus::Refunded]);

    resolve(ActivateCreditPack::class)->handle($pack);

    expect(CreditGrant::query()->where('source', CreditGrantSource::Topup)->count())->toBe(0)
        ->and($pack->fresh()?->status)->toBe(CreditPackStatus::Refunded);
});

it('sends each credit alert once when charges side by side hold the same period', function (): void {
    $workspace = Workspace::factory()->create();
    $period = resolve(UsagePeriods::class)->current($workspace);
    deduct($workspace, 0);
    UsagePeriod::query()->whereKey($period->id)->update(['credits_used' => 100]);
    CreditGrant::query()->update(['remaining' => 0]);
    $first = UsagePeriod::query()->findOrFail($period->id);
    $second = UsagePeriod::query()->findOrFail($period->id);

    resolve(NotifyCreditUsage::class)->handle($workspace, $first);
    resolve(NotifyCreditUsage::class)->handle($workspace, $second);

    Notification::assertSentToTimes($workspace->owner, CreditsRunningLow::class, 1);
    Notification::assertSentToTimes($workspace->owner, OutOfCredits::class, 1);
});

it('does not add a credit or a cent for float noise', function (): void {
    config()->set('ai.pricing.orchestration_fee_rate', 0.07);
    config()->set('billing.overage.credit_value_usd', 0.007);

    $turn = resolve(CreditMeter::class)->chatTurn(['tool_call_count' => 99]);

    expect($turn['orchestration'])->toBe(7)
        ->and(resolve(CreditOverage::class)->priceInCents(10))->toBe(7);
});
