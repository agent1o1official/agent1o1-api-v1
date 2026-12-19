<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Models\Admin\ProviderListing;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Turns the discovery screen's filters into a `ProviderListing` query. The list
 * endpoint and "import all matching" both go through here, so what an
 * operator sees is exactly what gets imported.
 *
 * @phpstan-type Filters array<string, mixed>
 */
class ProviderModelFilter
{
    public const array STATUSES = ['available', 'new', 'linked', 'ignored', 'missing', 'all'];

    public const array SORTS = ['name', 'newest', 'context', 'input_price', 'output_price', 'provider'];

    /**
     * The filters every query starts from when a request leaves them out.
     *
     * @var array{status: string, kind: list<string>}
     */
    public const array DEFAULTS = ['status' => 'available', 'kind' => ['chat']];

    /**
     * @param  Filters  $filters
     * @param  list<string>  $except  filter names to leave out (a facet counts across its own dimension)
     *
     * @return Builder<ProviderListing>
     */
    public function query(array $filters, array $except = []): Builder
    {
        $filters = $this->withDefaults($filters);
        $has = fn (string $name): bool => ! in_array($name, $except, true) && isset($filters[$name]) && $filters[$name] !== [] && $filters[$name] !== '';
        $query = ProviderListing::query();

        if ($has('provider')) {
            $query->whereIn('provider', Cast::strings((array) $filters['provider']));
        }

        if ($has('brand')) {
            $query->whereIn('brand', array_map(strtolower(...), Cast::strings((array) $filters['brand'])));
        }

        if ($has('kind') && ! in_array('all', Cast::strings((array) $filters['kind']), true)) {
            $query->whereIn('kind', Cast::strings((array) $filters['kind']));
        }

        if ($has('status')) {
            $this->applyStatus($query, Cast::string($filters['status']));
        }

        if ($has('q')) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], Cast::string($filters['q'])).'%';
            $query->where(fn (Builder $inner) => $inner->whereLike('model_id', $term)->orWhereLike('display_name', $term)->orWhereLike('brand', $term));
        }

        foreach (['tool_use', 'vision', 'reasoning'] as $capability) {
            if (! in_array($capability, $except, true) && array_key_exists($capability, $filters) && $filters[$capability] !== null) {
                $filters[$capability]
                    ? $query->where("capabilities->{$capability}", true)
                    : $query->where(fn (Builder $inner) => $inner->whereNull("capabilities->{$capability}")->orWhere("capabilities->{$capability}", false));
            }
        }

        if (! in_array('free', $except, true) && array_key_exists('free', $filters) && $filters['free'] !== null) {
            $query->where('is_free', (bool) $filters['free']);
        }

        if ($has('min_context')) {
            $query->where('context_window', '>=', Cast::int($filters['min_context']));
        }

        if ($has('max_input_price')) {
            $query->where(DB::raw($this->number('pricing->input')), '<=', Cast::float($filters['max_input_price']));
        }

        if ($has('max_output_price')) {
            $query->where(DB::raw($this->number('pricing->output')), '<=', Cast::float($filters['max_output_price']));
        }

        if ($has('canonical_key')) {
            $query->where('canonical_key', Cast::string($filters['canonical_key']));
        }

        return $query;
    }

    /**
     * @param  Builder<ProviderListing>  $query
     * @param  Filters  $filters
     *
     * @return Builder<ProviderListing>
     */
    public function sort(Builder $query, array $filters): Builder
    {
        $direction = ($filters['direction'] ?? null) === 'desc' ? 'desc' : 'asc';

        match ($filters['sort'] ?? 'name') {
            'newest' => $query->orderBy('first_seen_at', ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc'),
            'context' => $query->orderByRaw('context_window is null')->orderBy('context_window', $direction),
            'input_price' => $query->orderBy(DB::raw($this->number('pricing->input')), $direction),
            'output_price' => $query->orderBy(DB::raw($this->number('pricing->output')), $direction),
            'provider' => $query->orderBy('provider', $direction),
            default => $query->orderBy(DB::raw('coalesce(display_name, model_id)'), $direction),
        };

        return $query->orderBy('provider')->orderBy('model_id');
    }

    /**
     * Counts per provider, brand, kind and status for the filter sidebar.
     * Each dimension is counted with every other active filter applied but
     * its own left out, so picking one provider still shows the others.
     *
     * @param  Filters  $filters
     *
     * @return array{provider: array<string, int>, brand: array<string, int>, kind: array<string, int>, status: array<string, int>}
     */
    public function facets(array $filters): array
    {
        $count = fn (string $column): array => $this->query($filters, [$column])
            ->toBase()
            ->selectRaw(match ($column) {
                'brand' => 'brand as facet, count(*) as aggregate',
                'kind' => 'kind as facet, count(*) as aggregate',
                default => 'provider as facet, count(*) as aggregate',
            })
            ->groupBy($column)
            ->orderBy($column)
            ->get()
            ->filter(fn (object $row): bool => ($row->facet ?? null) !== null)
            ->mapWithKeys(fn (object $row): array => [Cast::string($row->facet ?? '') => Cast::int($row->aggregate ?? 0)])
            ->all();

        $status = [];

        foreach (self::STATUSES as $name) {
            $status[$name] = $this->query([...$filters, 'status' => $name])->count();
        }

        return [
            'provider' => $count('provider'),
            'brand' => $count('brand'),
            'kind' => $count('kind'),
            'status' => $status,
        ];
    }

    /**
     * @param  Filters  $filters
     *
     * @return Filters
     */
    public function withDefaults(array $filters): array
    {
        $filters['status'] = isset($filters['status']) && in_array($filters['status'], self::STATUSES, true) ? $filters['status'] : self::DEFAULTS['status'];
        $filters['kind'] = isset($filters['kind']) && $filters['kind'] !== [] ? $filters['kind'] : self::DEFAULTS['kind'];

        return $filters;
    }

    /**
     * @param  Builder<ProviderListing>  $query
     */
    private function applyStatus(Builder $query, string $status): void
    {
        match ($status) {
            'available' => $query->available(),
            'new' => $query->available()->recentlyAdded(Cast::int(config('model_discovery.new_window_days', 7))),
            'linked' => $query->linked(),
            'ignored' => $query->ignored(),
            'missing' => $query->missing(),
            default => null,
        };
    }

    /**
     * A JSON value as a number, so prices compare and sort numerically on
     * every database (PostgreSQL reads a JSON path as text).
     */
    /** @return literal-string */
    private function number(string $path): string
    {
        $field = $path === 'pricing->output' ? 'output' : 'input';

        return match ([(new ProviderListing)->getConnection()->getDriverName(), $field]) {
            ['pgsql', 'input'] => "cast(\"pricing\"->>'input' as double precision)",
            ['pgsql', 'output'] => "cast(\"pricing\"->>'output' as double precision)",
            ['mysql', 'input'], ['mariadb', 'input'] => "cast(json_unquote(json_extract(`pricing`, '$.\"input\"')) as decimal(20, 6))",
            ['mysql', 'output'], ['mariadb', 'output'] => "cast(json_unquote(json_extract(`pricing`, '$.\"output\"')) as decimal(20, 6))",
            default => $field === 'output' ? "cast(json_extract(\"pricing\", '$.\"output\"') as real)" : "cast(json_extract(\"pricing\", '$.\"input\"') as real)",
        };
    }
}
