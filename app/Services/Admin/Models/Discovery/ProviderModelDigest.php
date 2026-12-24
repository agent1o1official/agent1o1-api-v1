<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Enums\Admin\ProviderModelKind;
use App\Enums\Admin\ProviderModelSyncStatus;
use App\Models\Admin\ProviderListing;
use App\Models\Admin\ProviderModelPriceChange;
use App\Models\Admin\ProviderModelSync;
use App\Models\Ai\ModelRoute;
use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Integrations\Nodes\Cast;

/**
 * The week in model discovery, in one message instead of many: new chat
 * models, price changes still to look at, models the catalog routes to that
 * have gone, and providers that could not be read.
 */
class ProviderModelDigest
{
    public function __construct(private readonly SecurityAlerter $alerter) {}

    /**
     * @return array{new: array<string, int>, price_changes: array{open: int, on_catalog: int}, gone: int, failed_syncs: array<string, int>}
     */
    public function summary(int $days = 7): array
    {
        $since = now()->subDays($days);

        $gone = ProviderListing::query()->whereNotNull('model_catalog_id')->whereNotNull('missing_since')->get()
            ->filter(fn (ProviderListing $model): bool => ModelRoute::query()
                ->where('model_catalog_id', $model->model_catalog_id)
                ->where('execution_provider', $model->provider)
                ->where('execution_model_id', $model->model_id)
                ->where('is_enabled', true)
                ->exists())
            ->count();

        return [
            'new' => ProviderListing::query()->ofKind(ProviderModelKind::Chat)->whereNull('ignored_at')->where('first_seen_at', '>=', $since)
                ->selectRaw('provider, count(*) as aggregate')->groupBy('provider')->orderBy('provider')->toBase()->get()
                ->mapWithKeys(fn (object $row): array => [Cast::string($row->provider ?? '') => Cast::int($row->aggregate ?? 0)])->all(),
            'price_changes' => [
                'open' => ProviderModelPriceChange::query()->whereNull('acknowledged_at')->count(),
                'on_catalog' => ProviderModelPriceChange::query()->whereNull('acknowledged_at')->whereNotNull('model_catalog_id')->count(),
            ],
            'gone' => $gone,
            'failed_syncs' => ProviderModelSync::query()->where('status', ProviderModelSyncStatus::Failed->value)->where('created_at', '>=', $since)
                ->selectRaw('provider, count(*) as aggregate')->groupBy('provider')->orderBy('provider')->toBase()->get()
                ->mapWithKeys(fn (object $row): array => [Cast::string($row->provider ?? '') => Cast::int($row->aggregate ?? 0)])->all(),
        ];
    }

    /**
     * Sends the digest, unless there is nothing to say.
     *
     * @return array{new: array<string, int>, price_changes: array{open: int, on_catalog: int}, gone: int, failed_syncs: array<string, int>}
     */
    public function send(int $days = 7): array
    {
        $summary = $this->summary($days);
        $newTotal = array_sum($summary['new']);

        if ($newTotal === 0 && $summary['price_changes']['open'] === 0 && $summary['gone'] === 0 && $summary['failed_syncs'] === []) {
            return $summary;
        }

        $this->alerter->raise('provider_models_digest', sprintf(
            'Model discovery, last %d days: %d new chat model(s), %d price change(s) to review (%d on models you sell), %d gone model(s) still routed, %d failed provider read(s).',
            $days,
            $newTotal,
            $summary['price_changes']['open'],
            $summary['price_changes']['on_catalog'],
            $summary['gone'],
            array_sum($summary['failed_syncs']),
        ), $summary);

        return $summary;
    }
}
