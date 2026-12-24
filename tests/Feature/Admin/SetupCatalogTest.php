<?php

declare(strict_types=1);

use App\Enums\Admin\SetupOwnership;
use App\Enums\Admin\SuperAdminRole;
use App\Enums\Billing\ReferralOnPlan;
use App\Models\Admin\SetupSync;
use App\Models\Billing\Plan;
use App\Models\Billing\ReferralBlockedDomain;
use App\Models\Billing\ReferralProgram;
use App\Models\Integrations\Connector;
use App\Models\Integrations\NodeCategory;
use App\Services\Admin\Setup\Datasets\CreditPacksDataset;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Admin\System\Checks\SetupDataCheck;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('syncs every dataset once, then changes nothing until the code does', function (): void {
    expect(resolve(SetupDataCheck::class)->run()['status'])->toBe('down');

    $this->artisan('setup:catalog:sync')->expectsOutputToContain('applied')->assertSuccessful();
    expect(SetupSync::query()->count())->toBe(11)
        ->and(SetupSync::query()->where('status', 'applied')->count())->toBe(11)
        ->and(Plan::query()->count())->toBeGreaterThan(0);

    $this->artisan('setup:catalog:sync')->doesntExpectOutputToContain('applied')->assertSuccessful();
    $this->artisan('setup:catalog:status')->expectsOutputToContain('in sync')->assertSuccessful();
    expect(resolve(SetupDataCheck::class)->run()['status'])->toBe('healthy');

    SetupSync::query()->where('dataset', 'connectors')->update(['checksum' => 'old']);
    $this->artisan('setup:catalog:status')->expectsOutputToContain('out of date')->assertFailed();
    expect(resolve(SetupDataCheck::class)->run()['status'])->toBe('degraded');
});

it('syncs only the datasets named and what they need, and a dry run writes nothing', function (): void {
    $this->artisan('setup:catalog:sync', ['--only' => ['connectors'], '--dry-run' => true])->expectsOutputToContain('pending')->assertSuccessful();
    expect(Connector::query()->count())->toBe(0)->and(SetupSync::query()->count())->toBe(0);

    $this->artisan('setup:catalog:sync', ['--only' => ['connectors']])->assertSuccessful();
    expect(SetupSync::query()->orderBy('dataset')->pluck('dataset')->all())->toBe(['app-node-categories', 'app-taxonomy', 'connectors', 'node-categories'])
        ->and(Plan::query()->count())->toBe(0);

    $this->artisan('setup:catalog:sync', ['--only' => ['nothing-like-this']])->expectsOutputToContain('There is no setup dataset called [nothing-like-this]')->assertFailed();
});

it('keeps what an admin changed in the catalogue and puts back what the code owns', function (): void {
    syncSetup('connectors');
    $headers = superAdminHeaders(superAdmin(SuperAdminRole::Owner));
    $slack = Connector::query()->where('key', 'slack')->sole();
    $this->patchJson("/api/super-admin/v1/catalog/connectors/{$slack->id}", ['name' => 'Slack (team)', 'is_active' => false], $headers)->assertOk();
    $description = $slack->refresh()->description;
    $slack->update(['description' => 'Changed outside the admin panel']);
    NodeCategory::query()->where('kind', 'core')->first()?->update(['icon' => 'changed']);

    $this->artisan('setup:catalog:sync', ['--force' => true])->assertSuccessful();

    expect($slack->refresh()->name)->toBe('Slack (team)')
        ->and($slack->is_active)->toBeFalse()
        ->and($slack->description)->toBe($description)
        ->and($slack->adminEditedFields())->toBe(['name', 'is_active'])
        ->and(NodeCategory::query()->where('icon', 'changed')->exists())->toBeFalse();
});

it('makes the referral programme on a fresh install only, and keeps throwaway domains blocked', function (): void {
    syncSetup('referral-program');
    $program = ReferralProgram::query()->sole();
    expect($program->is_default)->toBeTrue()
        ->and($program->rules()->count())->toBe(7)
        ->and($program->max_stacked_plan_days)->toBe(365)
        ->and($program->rules()->where('trigger', 'first_payment')->pluck('if_already_on_plan')->unique()->all())->toBe([ReferralOnPlan::InvoiceCredit])
        ->and(ReferralBlockedDomain::query()->where('domain', 'mailinator.com')->exists())->toBeTrue();

    ReferralProgram::query()->delete();
    syncSetup('referral-program');

    expect(ReferralProgram::query()->count())->toBe(0);
});

it('stops the seeder when a setup dataset fails to sync', function (): void {
    app()->instance(CreditPacksDataset::class, new class extends SetupDatasetBase
    {
        public function key(): string
        {
            return 'credit-packs';
        }

        public function label(): string
        {
            return 'Credit packs';
        }

        public function ownership(): SetupOwnership
        {
            return SetupOwnership::Admin;
        }

        public function rows(): int
        {
            return 0;
        }

        public function apply(): void {}

        public function problems(): array
        {
            return ['Credit pack [starter] appears more than once.'];
        }
    });

    expect(fn () => $this->seed(DatabaseSeeder::class))->toThrow(RuntimeException::class, 'Setup sync failed: credit-packs (Credit pack [starter] appears more than once.)');
});
