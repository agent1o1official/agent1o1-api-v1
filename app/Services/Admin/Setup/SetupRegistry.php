<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup;

use App\Contracts\Admin\SetupDataset;
use App\Services\Admin\Setup\Datasets\AppNodeCategoriesDataset;
use App\Services\Admin\Setup\Datasets\AppTaxonomyDataset;
use App\Services\Admin\Setup\Datasets\ConnectorsDataset;
use App\Services\Admin\Setup\Datasets\CreditPacksDataset;
use App\Services\Admin\Setup\Datasets\ModelCatalogDataset;
use App\Services\Admin\Setup\Datasets\ModelPricesDataset;
use App\Services\Admin\Setup\Datasets\NodeCategoriesDataset;
use App\Services\Admin\Setup\Datasets\PlansDataset;
use App\Services\Admin\Setup\Datasets\ReferralProgramDataset;
use App\Services\Admin\Setup\Datasets\TemplateCollectionsDataset;
use App\Services\Admin\Setup\Datasets\TemplatesDataset;
use InvalidArgumentException;
use LogicException;

/** Know every setup dataset, and the order they must be synced in. */
final readonly class SetupRegistry
{
    /** @var list<class-string<SetupDataset>> */
    public const array DATASETS = [
        PlansDataset::class,
        CreditPacksDataset::class,
        ReferralProgramDataset::class,
        NodeCategoriesDataset::class,
        AppTaxonomyDataset::class,
        AppNodeCategoriesDataset::class,
        ConnectorsDataset::class,
        ModelCatalogDataset::class,
        ModelPricesDataset::class,
        TemplatesDataset::class,
        TemplateCollectionsDataset::class,
    ];

    /**
     * Get every dataset, keyed by key, dependencies first.
     *
     * @return array<string, SetupDataset>
     */
    public function all(): array
    {
        $datasets = [];

        foreach (self::DATASETS as $class) {
            $dataset = resolve($class);
            $datasets[$dataset->key()] = $dataset;
        }

        return $this->sorted($datasets);
    }

    /**
     * Get the named datasets and all they depend on, dependencies first.
     *
     * @param  list<string>  $keys
     *
     * @return array<string, SetupDataset>
     *
     * @throws InvalidArgumentException
     */
    public function only(array $keys): array
    {
        $all = $this->all();
        $wanted = [];

        foreach ($keys as $key) {
            if (! isset($all[$key])) {
                throw new InvalidArgumentException("There is no setup dataset called [{$key}]. Known: ".implode(', ', array_keys($all)).'.');
            }
        }

        $collect = function (string $key) use (&$collect, &$wanted, $all): void {
            if (isset($wanted[$key])) {
                return;
            }

            $wanted[$key] = true;

            foreach ($all[$key]->dependencies() as $dependency) {
                $collect($dependency);
            }
        };

        foreach ($keys as $key) {
            $collect($key);
        }

        return array_intersect_key($all, $wanted);
    }

    /**
     * Put the datasets in dependency order.
     *
     * @param  array<string, SetupDataset>  $datasets
     *
     * @return array<string, SetupDataset>
     *
     * @throws LogicException
     */
    private function sorted(array $datasets): array
    {
        $sorted = [];
        $visiting = [];
        $visit = function (string $key) use (&$visit, &$sorted, &$visiting, $datasets): void {
            if (isset($sorted[$key])) {
                return;
            }

            if (isset($visiting[$key])) {
                throw new LogicException("Setup datasets depend on each other in a loop at [{$key}].");
            }

            if (! isset($datasets[$key])) {
                throw new LogicException("A setup dataset depends on [{$key}], which is not registered.");
            }

            $visiting[$key] = true;

            foreach ($datasets[$key]->dependencies() as $dependency) {
                $visit($dependency);
            }

            unset($visiting[$key]);
            $sorted[$key] = $datasets[$key];
        };

        foreach (array_keys($datasets) as $key) {
            $visit($key);
        }

        return $sorted;
    }
}
