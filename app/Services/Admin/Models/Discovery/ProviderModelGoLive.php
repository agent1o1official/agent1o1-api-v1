<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Enums\Admin\ProviderModelKind;
use App\Enums\Ai\ModelPriceStatus;
use App\Models\Admin\ProviderListing;
use App\Models\Admin\SuperAdmin;
use App\Models\Ai\ModelPrice;
use App\Services\Admin\Models\SuperAdminModelService;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * "Go live" in one step: import the model if it is not in the catalog yet,
 * switch its route on and switch its catalog entry on, so members can pick
 * it. Only for a model whose price an operator has already verified: the
 * catalog's own rules (a route the platform can run, a price it can bill)
 * still apply, through the catalog's own service, and every step is audited.
 */
class ProviderModelGoLive
{
    public const int MAX_MODELS = 25;

    public function __construct(
        private readonly ProviderModelImporter $importer,
        private readonly SuperAdminModelService $models,
    ) {}

    /**
     * @param  Collection<int, ProviderListing>  $selected
     *
     * @return array{live: int, skipped: int, failed: int, results: list<array<string, mixed>>}
     */
    public function goLive(SuperAdmin $actor, Collection $selected, string $reason): array
    {
        if ($selected->count() > self::MAX_MODELS) {
            throw ValidationException::withMessages(['selection' => 'Take at most '.self::MAX_MODELS.' models live at once.']);
        }

        $reason = "[go live] {$reason}";
        $results = [];
        $eligible = [];

        foreach ($selected as $model) {
            $skip = match (true) {
                $model->ignored_at !== null => 'ignored',
                $model->missing_since !== null => 'missing',
                $model->kind !== ProviderModelKind::Chat => 'not_chat',
                ModelPrice::query()->where('provider', $model->provider)->where('model_id', $model->model_id)->first()?->status !== ModelPriceStatus::Verified => 'price_not_verified',
                default => null,
            };

            if ($skip !== null) {
                $results[$model->id] = $this->result($model, 'skipped', $skip);
            } else {
                $eligible[] = $model;
            }
        }

        $unlinked = array_values(array_filter($eligible, fn (ProviderListing $model): bool => $model->model_catalog_id === null));

        if ($unlinked !== []) {
            $this->importer->import($actor, ['ids' => array_map(fn (ProviderListing $model): string => $model->id, $unlinked)], [
                'mode' => 'auto', 'enable_routes' => true, 'import_prices' => false, 'include_non_chat' => false,
            ], $reason);
        }

        foreach ($eligible as $model) {
            $model->refresh();

            if ($model->model_catalog_id === null) {
                $results[$model->id] = $this->result($model, 'failed', 'It could not be added to the catalog. See the import history.');

                continue;
            }

            $results[$model->id] = $this->switchOn($actor, $model, $reason);
        }

        $results = array_values($results);

        return [
            'live' => count(array_filter($results, fn (array $result): bool => $result['outcome'] === 'live')),
            'skipped' => count(array_filter($results, fn (array $result): bool => $result['outcome'] === 'skipped')),
            'failed' => count(array_filter($results, fn (array $result): bool => $result['outcome'] === 'failed')),
            'results' => $results,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function switchOn(SuperAdmin $actor, ProviderListing $model, string $reason): array
    {
        $catalog = $model->modelCatalog()->firstOrFail();

        try {
            DB::transaction(function () use ($actor, $model, $catalog, $reason): void {
                $route = $catalog->routes()->where('execution_provider', $model->provider)->where('execution_model_id', $model->model_id)->first()
                    ?? $this->models->addRoute($actor, $catalog, ['execution_provider' => $model->provider, 'execution_model_id' => $model->model_id, 'is_enabled' => true], $reason);

                if (! $route->is_enabled) {
                    $this->models->updateRoute($actor, $catalog, $route, ['is_enabled' => true], $reason);
                }

                if (! $catalog->refresh()->is_active) {
                    $this->models->update($actor, $catalog, ['is_active' => true], $reason);
                }
            });
        } catch (HttpException|ValidationException $e) {
            return $this->result($model, 'failed', $e instanceof ValidationException ? Cast::string(collect($e->errors())->flatten()->first()) : $e->getMessage(), $catalog->slug);
        }

        return $this->result($model, 'live', null, $catalog->slug, $catalog->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function result(ProviderListing $model, string $outcome, ?string $message = null, ?string $slug = null, ?string $catalogId = null): array
    {
        return array_filter([
            'provider_model_id' => $model->id,
            'provider' => $model->provider,
            'model_id' => $model->model_id,
            'outcome' => $outcome,
            'model_catalog_id' => $catalogId,
            'catalog_slug' => $slug,
            'message' => $message,
        ], fn (mixed $value): bool => $value !== null);
    }
}
