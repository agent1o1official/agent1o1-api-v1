<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Enums\Admin\SuperAdminAbility;
use App\Models\Admin\ProviderModelImport;
use App\Models\Admin\ProviderModelImportRule;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Applies auto-import rules. After a nightly run, each enabled rule imports
 * the models first seen in that run that match its filter; "Run now" applies
 * a rule to everything that matches today. Imports run as the admin who made
 * the rule, always switched off (a rule never switches a route on), and with
 * prices only if that admin may set prices.
 */
class ProviderModelRuleRunner
{
    public function __construct(
        private readonly ProviderModelFilter $filter,
        private readonly ProviderModelImporter $importer,
    ) {}

    /**
     * @return list<ProviderModelImport>
     */
    public function runAll(CarbonInterface $since): array
    {
        return array_values(ProviderModelImportRule::query()
            ->where('is_enabled', true)->oldest()
            ->get()
            ->map(fn (ProviderModelImportRule $rule): ?ProviderModelImport => $this->run($rule, $since))
            ->filter()
            ->values()
            ->all());
    }

    /**
     * Runs one rule: on models first seen since `$since`, or on everything
     * that matches when it is null. Returns the import it started, if any.
     */
    public function run(ProviderModelImportRule $rule, ?CarbonInterface $since = null): ?ProviderModelImport
    {
        $actor = $rule->superAdmin;

        if ($actor === null) {
            return null;
        }

        $ids = $this->filter->query([...$rule->filter, 'status' => 'available'])
            ->when($since instanceof CarbonInterface, fn (Builder $query): Builder => $query->where('first_seen_at', '>=', $since))
            ->orderBy('canonical_key')
            ->limit(Cast::int(config('model_discovery.import.max_per_request', 1000)))
            ->pluck('id')
            ->all();
        $ids = Cast::strings($ids);

        $import = null;

        if ($ids !== []) {
            try {
                $import = $this->importer->import($actor, ['ids' => $ids], [
                    ...$rule->options,
                    'enable_routes' => false,
                    'import_prices' => (bool) ($rule->options['import_prices'] ?? false) && $actor->hasAbility(SuperAdminAbility::ModelsPrices),
                ], "Auto-import rule \"{$rule->name}\"");
            } catch (ValidationException) {
                $import = null;
            }
        }

        $rule->forceFill([
            'last_run_at' => now(),
            'last_imported' => count($ids),
            'last_import_id' => $import instanceof ProviderModelImport ? $import->id : $rule->last_import_id,
        ])->save();

        return $import;
    }
}
