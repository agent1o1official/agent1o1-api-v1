<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Models\Admin\ProviderListing;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The staged models a bulk action applies to: either the ids ticked on the
 * screen, or everything the screen's filters match (through the same
 * `ProviderModelFilter` the list uses). Capped, so one click cannot queue an
 * unbounded amount of work.
 */
class ProviderModelSelection
{
    public function __construct(private readonly ProviderModelFilter $filter) {}

    /**
     * @param  array{ids?: list<string>, filter?: array<string, mixed>}  $selection
     *
     * @return Collection<int, ProviderListing>
     *
     * @throws ValidationException when it is empty or over the cap
     */
    public function resolve(array $selection): Collection
    {
        $max = Cast::int(config('model_discovery.import.max_per_request', 1000));

        $models = isset($selection['ids'])
            ? ProviderListing::query()->whereKey($selection['ids'])->orderBy('canonical_key')->orderBy('provider')->limit($max + 1)->get()
            : $this->filter->query((array) ($selection['filter'] ?? []))->orderBy('canonical_key')->orderBy('provider')->limit($max + 1)->get();

        if ($models->count() > $max) {
            throw ValidationException::withMessages(['selection' => "That selects more than {$max} models. Narrow the filters, or work through them in parts."]);
        }

        if ($models->isEmpty()) {
            throw ValidationException::withMessages(['selection' => 'Nothing matches that selection.']);
        }

        return $models;
    }
}
