<?php

declare(strict_types=1);

namespace App\Services\Ai\Usage;

use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Services\Ai\Providers\AiProviderSettings;
use App\Services\Integrations\Nodes\Cast;

/**
 * Show recorded model calls to members under the model's catalogue name and where it ran ("Anthropic", "Your OpenAI key"),
 * never the supplier or model id the platform used behind it.
 */
final readonly class UsageLabels
{
    public function __construct(private AiProviderSettings $providers) {}

    /**
     * Regroup rows of provider, model and own_key by model name and source, summing the counts.
     *
     * @param  iterable<object>  $rows
     * @param  list<string>  $counts  the numeric columns to carry and sum
     *
     * @return list<array<string, mixed>>
     */
    public function group(iterable $rows, array $counts): array
    {
        $rows = is_array($rows) ? $rows : iterator_to_array($rows, false);
        $routes = ModelRoute::query()->whereIn('execution_model_id', array_values(array_unique(array_map(fn (object $row): string => Cast::string($row->model ?? ''), $rows))))->with('modelCatalog')->get();
        /** @var array<string, array<string, mixed>> $grouped */
        $grouped = [];

        foreach ($rows as $row) {
            $provider = Cast::string($row->provider ?? '');
            $model = Cast::string($row->model ?? '');
            $ownKey = (bool) ($row->own_key ?? false);
            $route = $routes->first(fn (ModelRoute $route): bool => $route->execution_provider === $provider && $route->execution_model_id === $model)
                ?? $routes->first(fn (ModelRoute $route): bool => $route->execution_model_id === $model);
            $catalog = $route?->modelCatalog;
            $name = $catalog instanceof ModelCatalog ? $catalog->display_name : 'Other model';
            $source = $ownKey ? "Your {$this->providers->label($provider)} key" : ($catalog instanceof ModelCatalog && filled($catalog->brand) ? $this->providers->label($catalog->brand) : 'Platform');
            $key = "{$name}\n{$source}";
            $grouped[$key] ??= ['model' => $name, 'source' => $source, 'own_key' => $ownKey, ...array_fill_keys($counts, 0)];

            foreach ($counts as $count) {
                $grouped[$key][$count] = Cast::int($grouped[$key][$count]) + Cast::int($row->{$count} ?? 0);
            }
        }

        return array_values($grouped);
    }
}
