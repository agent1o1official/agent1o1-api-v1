<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Enums\Admin\ProviderModelKind;
use App\Models\Admin\ProviderListing;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;

/**
 * What a scheduled discovery run tells the operators: new chat models worth
 * a look, and (the one that matters) a model the catalog routes to with an
 * enabled route that its provider has stopped listing, before calls to it
 * start failing.
 */
class ProviderModelAlerts
{
    public function __construct(private readonly SecurityAlerter $alerter) {}

    public function afterRun(CarbonInterface $since): void
    {
        $this->newModels($since);
        $this->missingLinkedModels();
    }

    private function newModels(CarbonInterface $since): void
    {
        $counts = ProviderListing::query()
            ->ofKind(ProviderModelKind::Chat)
            ->whereNull('ignored_at')
            ->where('first_seen_at', '>=', $since)
            ->selectRaw('provider, count(*) as aggregate')
            ->groupBy('provider')
            ->orderBy('provider')
            ->pluck('aggregate', 'provider')
            ->map(fn (mixed $count): int => Cast::int($count));

        if ($counts->sum() === 0) {
            return;
        }

        $this->alerter->raise('provider_models_new', sprintf(
            '%d new chat model(s) found (%s).',
            Cast::int($counts->sum()),
            $counts->map(fn (int $count, string $provider): string => "{$provider}: {$count}")->implode(', '),
        ), ['counts' => $counts->all()]);
    }

    private function missingLinkedModels(): void
    {
        $days = Cast::int(config('model_discovery.missing_alert_after_days', 2));

        $missing = ProviderListing::query()
            ->with('modelCatalog')
            ->whereNotNull('model_catalog_id')
            ->where('missing_since', '<=', now()->subDays($days))
            ->get()
            ->filter(fn (ProviderListing $model): bool => ModelRoute::query()
                ->where('model_catalog_id', $model->model_catalog_id)
                ->where('execution_provider', $model->provider)
                ->where('execution_model_id', $model->model_id)
                ->where('is_enabled', true)
                ->exists());

        if ($missing->isEmpty()) {
            return;
        }

        $this->alerter->raise('provider_model_missing', sprintf(
            '%d model(s) the catalog routes to are no longer listed by their provider: calls to them may start failing.',
            $missing->count(),
        ), ['models' => $missing->map(fn (ProviderListing $model): array => [
            'catalog_slug' => $model->modelCatalog?->slug,
            'route' => "{$model->provider}:{$model->model_id}",
            'missing_since' => $model->missing_since?->toIso8601String(),
        ])->values()->all()]);
    }
}
