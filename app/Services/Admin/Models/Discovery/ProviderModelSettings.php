<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Models\Admin\ProviderModelImportRule;
use App\Models\Admin\ProviderModelPriceChange;
use App\Models\Admin\ProviderModelSavedFilter;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Support\Facades\DB;

/**
 * The standing settings of model discovery (auto-import rules, saved
 * filters) and acknowledging price changes. Each change is audited.
 */
class ProviderModelSettings
{
    public function __construct(private readonly AdminAudit $audit) {}

    /**
     * @param  array{name: string, filter: array<string, mixed>, options: array<string, mixed>, is_enabled?: bool}  $data
     */
    public function createRule(SuperAdmin $actor, array $data, string $reason): ProviderModelImportRule
    {
        return DB::transaction(function () use ($actor, $data, $reason): ProviderModelImportRule {
            $rule = ProviderModelImportRule::query()->create([...$data, 'super_admin_id' => $actor->getKey()]);

            $this->audit->record($actor, 'models.discovery.rule.created', $rule, null, $this->ruleSnapshot($rule), $reason);

            return $rule;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRule(SuperAdmin $actor, ProviderModelImportRule $rule, array $data, string $reason): ProviderModelImportRule
    {
        return DB::transaction(function () use ($actor, $rule, $data, $reason): ProviderModelImportRule {
            $before = $this->ruleSnapshot($rule);
            $rule->fill($data)->save();

            $this->audit->record($actor, 'models.discovery.rule.updated', $rule, $before, $this->ruleSnapshot($rule), $reason);

            return $rule;
        });
    }

    public function deleteRule(SuperAdmin $actor, ProviderModelImportRule $rule, string $reason): void
    {
        DB::transaction(function () use ($actor, $rule, $reason): void {
            $this->audit->record($actor, 'models.discovery.rule.deleted', $rule, $this->ruleSnapshot($rule), null, $reason);
            $rule->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function saveFilter(SuperAdmin $actor, string $name, array $filters): ProviderModelSavedFilter
    {
        $filter = ProviderModelSavedFilter::query()->create(['name' => $name, 'filters' => $filters, 'super_admin_id' => $actor->getKey()]);

        $this->audit->record($actor, 'models.discovery.filter.saved', $filter, null, ['name' => $name, 'filters' => $filters]);

        return $filter;
    }

    public function deleteFilter(SuperAdmin $actor, ProviderModelSavedFilter $filter): void
    {
        $this->audit->record($actor, 'models.discovery.filter.deleted', $filter, ['name' => $filter->name, 'filters' => $filter->filters]);
        $filter->delete();
    }

    /**
     * @param  list<string>  $ids
     */
    public function acknowledgePriceChanges(SuperAdmin $actor, array $ids, string $reason): int
    {
        return DB::transaction(function () use ($actor, $ids, $reason): int {
            $count = ProviderModelPriceChange::query()->whereKey($ids)->whereNull('acknowledged_at')
                ->update(['acknowledged_at' => now(), 'acknowledged_by' => $actor->getKey()]);

            $this->audit->record($actor, 'models.discovery.price_changes.acknowledged', null, null, ['count' => $count, 'ids' => array_slice($ids, 0, 100)], $reason);

            return $count;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function ruleSnapshot(ProviderModelImportRule $rule): array
    {
        return ['name' => $rule->name, 'filter' => $rule->filter, 'options' => $rule->options, 'is_enabled' => $rule->is_enabled];
    }
}
