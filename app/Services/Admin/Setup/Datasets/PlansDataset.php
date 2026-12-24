<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Models\Billing\Plan;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Integrations\Nodes\Cast;

/** The plans the app starts with; after that the Super Admin pricing manager owns them, so a sync only creates missing ones. */
final class PlansDataset extends SetupDatasetBase
{
    /** Get its key. */
    public function key(): string
    {
        return 'plans';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'Plans';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Admin;
    }

    /** Count its rows. */
    public function rows(): int
    {
        return Plan::query()->count();
    }

    /** Create the plans that don't exist yet. */
    public function apply(): void
    {
        foreach ($this->plans() as $sortOrder => $plan) {
            Plan::query()->firstOrCreate(['slug' => $plan['slug']], [...$plan, 'sort_order' => $sortOrder]);
        }
    }

    /**
     * Find mistakes in the plans.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $plans = $this->plans();
        $problems = array_map(fn (string $slug): string => "Plan [{$slug}] appears more than once.", $this->duplicates(array_column($plans, 'slug')));

        foreach ($plans as $plan) {
            foreach ($this->missing($plan, ['name', 'slug', 'limits']) as $field) {
                $problems[] = 'Plan ['.Cast::string($plan['slug'] ?? '?')."] has no {$field}.";
            }
        }

        if (! in_array(config()->string('billing.default_plan'), array_column($plans, 'slug'), true)) {
            $problems[] = 'The default plan ['.config()->string('billing.default_plan').'] (billing.default_plan) is not among the plans.';
        }

        return $problems;
    }

    /**
     * Get the data files it reads.
     *
     * @return list<string>
     */
    protected function dataFiles(): array
    {
        return [$this->setupPath('plans.php')];
    }

    /**
     * Get the plans.
     *
     * @return list<array<string, mixed>>
     */
    private function plans(): array
    {
        return Cast::rows(require $this->setupPath('plans.php'));
    }
}
