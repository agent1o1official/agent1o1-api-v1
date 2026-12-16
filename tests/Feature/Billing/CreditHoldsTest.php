<?php

declare(strict_types=1);

use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Billing\CreditHold;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Billing\Credits\CreditHolds;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(PlanSeeder::class);
    $this->workspace = Workspace::factory()->create();
    $this->gate = resolve(CreditGate::class);
    $this->holds = resolve(CreditHolds::class);
});

it('keeps work running side by side from starting on the same last credits', function (): void {
    $theirs = CreditHold::query()->create(['workspace_id' => $this->workspace->id, 'credits' => 100, 'expires_at' => now()->addMinutes(30)]);
    $start = fn (): string => $this->holds->during($this->workspace, 15, fn (): string => 'ran', fn () => $this->gate->assertCanSpend($this->workspace));

    expect($start)->toThrow(InsufficientCredits::class)
        ->and(CreditHold::query()->count())->toBe(1);

    $this->gate->assertCanSpend($this->workspace, countHolds: false);
    $theirs->delete();

    expect($start())->toBe('ran')->and(CreditHold::query()->count())->toBe(0);
});

it('shares one hold with the work done inside, and lets go when the work fails', function (): void {
    $this->holds->during($this->workspace, 100, function (): void {
        $this->gate->assertCanSpend($this->workspace);
        $this->holds->during($this->workspace, 5, function (): void {
            expect(CreditHold::query()->sole()->credits)->toBe(100);
        });
    });

    expect(fn () => $this->holds->during($this->workspace, 5, fn (): never => throw new RuntimeException('Broken')))->toThrow(RuntimeException::class)
        ->and(CreditHold::query()->count())->toBe(0);
});

it('forgets a hold whose worker died', function (): void {
    CreditHold::query()->create(['workspace_id' => $this->workspace->id, 'credits' => 100, 'expires_at' => now()->subMinute()]);

    $this->gate->assertCanSpend($this->workspace);
    $this->artisan('credits:expire')->assertSuccessful();

    expect(CreditHold::query()->count())->toBe(0);
});
