<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Contracts\Admin\ProviderModelSource;
use App\Enums\Admin\ProviderModelSyncStatus;
use App\Models\Admin\ProviderListing;
use App\Models\Admin\ProviderModelPriceChange;
use App\Models\Admin\ProviderModelSync;
use App\Models\Admin\SuperAdmin;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Reads a provider's model list into `provider_models`. Only new and changed
 * rows are written (by fingerprint), models the list no longer has are
 * marked missing rather than deleted, and every row's link to the catalog
 * is brought in line with `model_routes`. A fetch that fails changes nothing
 * that was staged before: it is recorded on the sync row and alerted.
 *
 * Never writes to the catalog, its routes or its prices.
 */
class ProviderModelSyncer
{
    public function __construct(
        private readonly ProviderModelSources $sources,
        private readonly SecurityAlerter $alerter,
    ) {}

    /**
     * A sync row waiting for a queue worker, so the dashboard shows it at once
     * and a second sync of the provider can be refused while it waits.
     */
    public function queue(string $provider, string $trigger, ?SuperAdmin $actor = null): ProviderModelSync
    {
        return ProviderModelSync::query()->create([
            'provider' => $provider,
            'status' => ProviderModelSyncStatus::Queued,
            'trigger' => $trigger,
            'super_admin_id' => $actor?->getKey(),
        ]);
    }

    /**
     * Whether a sync of the provider is already waiting or running. A row
     * older than ten minutes is a job that died, and no longer counts.
     */
    public function isActive(string $provider): bool
    {
        return ProviderModelSync::query()
            ->where('provider', $provider)
            ->whereIn('status', [ProviderModelSyncStatus::Queued->value, ProviderModelSyncStatus::Running->value])
            ->where('created_at', '>=', now()->subMinutes(10))
            ->exists();
    }

    public function sync(string $provider, string $trigger, ?SuperAdmin $actor = null, ?ProviderModelSync $run = null): ProviderModelSync
    {
        $run ??= $this->queue($provider, $trigger, $actor);
        $run->forceFill(['status' => ProviderModelSyncStatus::Running, 'started_at' => now()])->save();

        $source = $this->sources->for($provider);

        try {
            if (! $source instanceof ProviderModelSource) {
                throw new RuntimeException("There is no model list source for [{$provider}].");
            }

            if (! $source->isAvailable()) {
                throw new RuntimeException("The platform has no key or address for [{$provider}], so its model list cannot be read.");
            }

            $models = $source->fetch();
        } catch (Throwable $e) {
            return $this->fail($run, DiscoveryErrors::scrub($e->getMessage(), $source?->secrets() ?? []));
        }

        $counts = $this->store($provider, $models);
        $this->reconcileLinks($provider);

        $run->forceFill([
            'status' => ProviderModelSyncStatus::Succeeded,
            'found_count' => count($models),
            'new_count' => $counts['new'],
            'changed_count' => $counts['changed'],
            'missing_count' => $counts['missing'],
            'price_changed_count' => count($counts['price_changes']),
            'finished_at' => now(),
        ])->save();

        $this->alertPriceChanges($run, $counts['price_changes']);

        return $run;
    }

    /**
     * Fills what a provider leaves out (context window, capabilities, price)
     * from OpenRouter's row for the same model, and says so in
     * `enriched_from`. A value the provider reported is never overwritten. A
     * borrowed price is for display only: an import never puts it in the
     * price book.
     */
    public function enrich(): int
    {
        $reference = ProviderListing::query()
            ->where('provider', 'openrouter')
            ->whereNull('missing_since')
            ->get(['canonical_key', 'context_window', 'capabilities', 'pricing'])
            ->groupBy('canonical_key')
            ->map(fn (Collection $rows): ?ProviderListing => $rows->first());

        $enriched = 0;

        ProviderListing::query()
            ->where('provider', '!=', 'openrouter')
            ->whereIn('canonical_key', $reference->keys()->all())
            ->where(fn (Builder $query) => $query->whereNull('context_window')->orWhereNull('capabilities')->orWhereNull('pricing'))
            ->chunkById(500, function (Collection $rows) use ($reference, &$enriched): void {
                foreach ($rows as $row) {
                    $source = $reference->get($row->canonical_key);

                    if (! $source instanceof ProviderListing) {
                        continue;
                    }
                    $from = (array) ($row->enriched_from ?? []);
                    $changes = [];

                    foreach (['context_window', 'capabilities', 'pricing'] as $field) {
                        if ($row->{$field} === null && $source->{$field} !== null) {
                            $changes[$field] = $source->{$field};
                            $from[$field] = 'openrouter';
                        }
                    }

                    if ($changes !== []) {
                        $row->forceFill([...$changes, 'enriched_from' => $from])->save();
                        $enriched++;
                    }
                }
            });

        return $enriched;
    }

    /**
     * @param  list<DiscoveredModel>  $models
     *
     * @return array{new: int, changed: int, missing: int, price_changes: list<ProviderModelPriceChange>}
     */
    private function store(string $provider, array $models): array
    {
        $now = now();
        $existing = ProviderListing::query()->where('provider', $provider)->pluck('fingerprint', 'model_id')->all();
        $seen = [];
        $rows = [];
        $unchanged = [];
        $new = 0;
        $changed = 0;

        foreach ($models as $model) {
            if (isset($seen[$model->modelId])) {
                continue;
            }

            $seen[$model->modelId] = true;
            $fingerprint = $model->fingerprint();

            if (($existing[$model->modelId] ?? null) === $fingerprint) {
                $unchanged[] = $model->modelId;

                continue;
            }

            array_key_exists($model->modelId, $existing) ? $changed++ : $new++;
            $rows[] = $this->row($model, $fingerprint, $now);
        }

        $fingerprints = [];

        foreach ($existing as $id => $value) {
            if (is_string($value)) {
                $fingerprints[(string) $id] = $value;
            }
        }

        $before = $this->pricesBefore($provider, $rows, $fingerprints);

        foreach (array_chunk($rows, max(1, Cast::int(config('model_discovery.upsert_chunk', 200)))) as $chunk) {
            ProviderListing::query()->upsert($chunk, ['provider', 'model_id'], [
                'canonical_key', 'display_name', 'brand', 'kind', 'context_window', 'max_output_tokens',
                'input_modalities', 'output_modalities', 'capabilities', 'pricing', 'is_free', 'enriched_from',
                'fingerprint', 'raw', 'last_seen_at', 'missing_since', 'updated_at',
            ]);
        }

        foreach (array_chunk($unchanged, 500) as $chunk) {
            ProviderListing::query()->where('provider', $provider)->whereIn('model_id', $chunk)->toBase()->update(['last_seen_at' => $now, 'missing_since' => null]);
        }

        $missing = 0;

        foreach (array_chunk(array_values(array_diff(array_keys($existing), array_keys($seen))), 500) as $chunk) {
            $missing += ProviderListing::query()->where('provider', $provider)->whereIn('model_id', $chunk)->whereNull('missing_since')->toBase()->update(['missing_since' => $now]);
        }

        return ['new' => $new, 'changed' => $changed, 'missing' => $missing, 'price_changes' => $this->recordPriceChanges($provider, $before, $now)];
    }

    /**
     * The price each changed row carried before this sync, when it was the
     * provider's own (not one borrowed by enrichment).
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $existing  model id => fingerprint
     *
     * @return array<string, array{pricing: array<string, mixed>}>
     */
    private function pricesBefore(string $provider, array $rows, array $existing): array
    {
        $changedIds = array_values(array_filter(array_column($rows, 'model_id'), fn (mixed $id): bool => is_string($id) && array_key_exists($id, $existing)));
        $before = [];

        foreach (array_chunk($changedIds, 500) as $chunk) {
            foreach (ProviderListing::query()->where('provider', $provider)->whereIn('model_id', $chunk)->get(['model_id', 'pricing', 'enriched_from']) as $row) {
                if ($row->pricing !== null && ! isset($row->enriched_from['pricing'])) {
                    $before[$row->model_id] = ['pricing' => $row->pricing];
                }
            }
        }

        return $before;
    }

    /**
     * Keeps a record of every provider-reported price that moved.
     *
     * @param  array<string, array{pricing: array<string, mixed>}>  $before
     *
     * @return list<ProviderModelPriceChange>
     */
    private function recordPriceChanges(string $provider, array $before, CarbonInterface $now): array
    {
        if ($before === []) {
            return [];
        }

        $changes = [];

        foreach (ProviderListing::query()->where('provider', $provider)->whereIn('model_id', array_keys($before))->get() as $row) {
            $ratio = ProviderModelPriceChange::ratio($before[$row->model_id]['pricing'], $row->pricing);

            if ($ratio === null) {
                continue;
            }

            $changes[] = ProviderModelPriceChange::query()->create([
                'provider_model_id' => $row->id,
                'provider' => $provider,
                'model_id' => $row->model_id,
                'model_catalog_id' => $row->model_catalog_id,
                'old_pricing' => $before[$row->model_id]['pricing'],
                'new_pricing' => $row->pricing,
                'change_ratio' => round($ratio, 6),
                'detected_at' => $now,
            ]);
        }

        return $changes;
    }

    /**
     * A price change matters most on a model the catalog sells: what members
     * are billed may no longer cover what it costs.
     *
     * @param  list<ProviderModelPriceChange>  $changes
     */
    private function alertPriceChanges(ProviderModelSync $run, array $changes): void
    {
        $sold = array_values(array_filter($changes, fn (ProviderModelPriceChange $change): bool => $change->model_catalog_id !== null));

        if ($sold === []) {
            return;
        }

        $this->alerter->raise('provider_model_price_changed', sprintf(
            '%s changed the list price of %d model(s) the catalog sells.',
            $run->provider,
            count($sold),
        ), ['changes' => array_map(fn (ProviderModelPriceChange $change): array => [
            'model' => "{$change->provider}:{$change->model_id}",
            'old' => ['input' => $change->old_pricing['input'] ?? null, 'output' => $change->old_pricing['output'] ?? null],
            'new' => ['input' => $change->new_pricing['input'] ?? null, 'output' => $change->new_pricing['output'] ?? null],
            'change_pct' => round($change->change_ratio * 100, 1),
        ], array_slice($sold, 0, 50))]);
    }

    /**
     * One row for `upsert()`, which skips casts: JSON is encoded here. A
     * changed row starts over without enrichment (`enrich()` runs again
     * after every sync) and keeps its `first_seen_at`, its link and whether
     * it is ignored.
     *
     * @return array<string, mixed>
     */
    private function row(DiscoveredModel $model, string $fingerprint, CarbonInterface $now): array
    {
        $json = fn (?array $value): ?string => $value === null ? null : (string) json_encode($value);

        return [
            'id' => (string) Str::uuid7(),
            'provider' => $model->provider,
            'model_id' => $model->modelId,
            'canonical_key' => $model->canonicalKey(),
            'display_name' => $model->displayName === null ? null : mb_substr($model->displayName, 0, 255),
            'brand' => $model->brand === null ? null : mb_substr($model->brand, 0, 255),
            'kind' => $model->kind->value,
            'context_window' => $model->contextWindow,
            'max_output_tokens' => $model->maxOutputTokens,
            'input_modalities' => $json($model->inputModalities),
            'output_modalities' => $json($model->outputModalities),
            'capabilities' => $json($model->capabilities),
            'pricing' => $json($model->pricing),
            'is_free' => $model->isFree,
            'enriched_from' => null,
            'fingerprint' => $fingerprint,
            'raw' => $json($model->raw),
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'missing_since' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * Points every row of the provider at the catalog entry that has a route
     * for it, and unlinks rows whose route is gone, so routes added on the
     * catalog screens show as linked too.
     */
    private function reconcileLinks(string $provider): void
    {
        $routes = ModelRoute::query()->where('execution_provider', $provider)->pluck('model_catalog_id', 'execution_model_id')->all();

        ProviderListing::query()
            ->where('provider', $provider)
            ->where(fn (Builder $query) => $query->whereNotNull('model_catalog_id')->orWhereIn('model_id', array_keys($routes) ?: ['']))
            ->chunkById(500, function (Collection $rows) use ($routes): void {
                foreach ($rows as $row) {
                    $catalogId = $routes[$row->model_id] ?? null;

                    if ($row->model_catalog_id !== $catalogId) {
                        $row->forceFill(['model_catalog_id' => $catalogId])->save();
                    }
                }
            });
    }

    private function fail(ProviderModelSync $run, string $error): ProviderModelSync
    {
        $run->forceFill([
            'status' => ProviderModelSyncStatus::Failed,
            'error' => $error,
            'finished_at' => now(),
        ])->save();

        $this->alerter->raise('provider_sync_failed', "The model list of [{$run->provider}] could not be read.", [
            'provider' => $run->provider,
            'error' => $error,
            'sync_id' => $run->id,
        ]);

        return $run;
    }
}
