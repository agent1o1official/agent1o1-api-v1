<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Concerns;

use App\Models\Admin\ProviderListing;
use App\Services\Admin\Models\Discovery\DiscoveryFilterRules;
use App\Services\Integrations\Nodes\Cast;
use Closure;

/**
 * A bulk action names its models one of two ways, never both: the `ids`
 * ticked on the screen, or the screen's `filter` ("everything matching").
 */
trait SelectsProviderModels
{
    /**
     * @return array<string, mixed>
     */
    protected function selectionRules(): array
    {
        $max = config()->integer('model_discovery.import.max_per_request', 1000);

        return [
            'ids' => ['required_without:filter', 'prohibits:filter', 'array', 'min:1', "max:{$max}", function (string $attribute, mixed $value, Closure $fail): void {
                $ids = array_values(array_unique(array_filter((array) $value, is_string(...))));

                if (count($ids) !== count((array) $value) || ProviderListing::query()->whereKey($ids)->count() !== count($ids)) {
                    $fail('Every id must be a staged provider model, listed once.');
                }
            }],
            'ids.*' => ['uuid'],
            'filter' => ['required_without:ids', 'array'],
            ...DiscoveryFilterRules::rules('filter.'),
        ];
    }

    /**
     * @return array{ids: list<string>}|array{filter: array<string, mixed>}
     */
    public function selection(): array
    {
        if ($this->has('ids')) {
            return ['ids' => Cast::strings($this->validated('ids'))];
        }

        return ['filter' => DiscoveryFilterRules::normalize(Cast::array($this->validated('filter', [])))];
    }
}
