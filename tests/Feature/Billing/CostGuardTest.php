<?php

declare(strict_types=1);

use App\Actions\Billing\DeductCredits;
use App\Exceptions\Billing\CostLimitReached;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Guardrails\CostGuard;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(PlanSeeder::class);
    Notification::fake();
    $this->free = Workspace::factory()->create();
    $this->paid = Workspace::factory()->create();
    Subscription::factory()->for($this->paid)->create(['plan_id' => Plan::query()->where('slug', 'pro')->value('id')]);
});

/** Get which limit stops the workspace, or null when it may start. */
function stoppedBy(Workspace $workspace): ?string
{
    try {
        resolve(CostGuard::class)->assertCanStart($workspace);

        return null;
    } catch (CostLimitReached $exception) {
        return $exception->limit;
    }
}

it('stops only free and trial workspaces, or everyone, with the kill switch', function (string $switch, ?string $free, ?string $paid): void {
    config()->set('billing.guardrails.kill_switch', $switch);

    expect(stoppedBy($this->free))->toBe($free)->and(stoppedBy($this->paid))->toBe($paid);
})->with([
    'off' => ['off', null, null],
    'free and trial' => ['free_and_trial', 'kill_switch', null],
    'everyone' => ['everyone', 'kill_switch', 'kill_switch'],
]);

it("stops a workspace at its plan's daily AI spend", function (): void {
    resolve(DeductCredits::class)->handle($this->free, 40, User::factory()->create());

    expect(stoppedBy($this->free))->toBe('ai_cost_daily');

    $this->travel(1)->day();

    expect(stoppedBy($this->free))->toBeNull();
});

it('pauses free and trial usage at the platform budget and everyone at the hard stop', function (): void {
    config()->set('billing.guardrails.platform_daily_budget_usd', 1.0);
    resolve(DeductCredits::class)->handle($this->paid, 200, User::factory()->create());

    expect(stoppedBy($this->free))->toBe('platform_daily_budget')->and(stoppedBy($this->paid))->toBeNull();

    resolve(DeductCredits::class)->handle($this->paid, 100, User::factory()->create());
    cache()->flush();

    expect(stoppedBy($this->paid))->toBe('platform_hard_stop');
});

it('pauses a throttled workspace until the throttle ends', function (): void {
    resolve(CostGuard::class)->throttle($this->paid, now()->addHour());

    expect(stoppedBy($this->paid))->toBe('workspace_throttled');
});
