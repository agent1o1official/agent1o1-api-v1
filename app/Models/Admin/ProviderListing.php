<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\ProviderModelKind;
use App\Models\Ai\ModelCatalog;
use Carbon\CarbonImmutable;
use Database\Factories\Admin\ProviderListingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One model a provider lists, staged by model discovery (see
 * `ProviderModelSyncer`). Never shown to end users: a row reaches the catalog
 * only through an import, which creates or extends a `ModelCatalog` entry
 * through the catalog's own service. `model_catalog_id` is the entry this
 * model is a route of, kept in step with `model_routes` on every sync.
 *
 * @property string $id
 * @property ?CarbonImmutable $created_at
 * @property string $provider
 * @property string $model_id
 * @property string $canonical_key
 * @property ?string $display_name
 * @property ?string $brand
 * @property ProviderModelKind $kind
 * @property ?int $context_window
 * @property ?int $max_output_tokens
 * @property ?list<string> $input_modalities
 * @property ?list<string> $output_modalities
 * @property ?array<string, mixed> $capabilities
 * @property ?array<string, mixed> $pricing
 * @property bool $is_free
 * @property ?array<string, mixed> $enriched_from
 * @property string $fingerprint
 * @property ?array<string, mixed> $raw
 * @property ?string $model_catalog_id
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property ?CarbonImmutable $missing_since
 * @property ?CarbonImmutable $ignored_at
 * @property ?string $ignored_by
 */
#[Table('provider_models')]
#[Fillable(['provider', 'model_id', 'canonical_key', 'display_name', 'brand', 'kind', 'context_window', 'max_output_tokens', 'input_modalities', 'output_modalities', 'capabilities', 'pricing', 'is_free', 'enriched_from', 'fingerprint', 'raw', 'model_catalog_id', 'first_seen_at', 'last_seen_at', 'missing_since', 'ignored_at', 'ignored_by'])]
class ProviderListing extends Model
{
    /** @use HasFactory<ProviderListingFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ProviderModelKind::class,
            'context_window' => 'integer',
            'max_output_tokens' => 'integer',
            'input_modalities' => 'array',
            'output_modalities' => 'array',
            'capabilities' => 'array',
            'pricing' => 'array',
            'is_free' => 'boolean',
            'enriched_from' => 'array',
            'raw' => 'array',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'missing_since' => 'datetime',
            'ignored_at' => 'datetime',
        ];
    }

    /**
     * The catalog entry this model is a route of, if any.
     *
     * @return BelongsTo<ModelCatalog, $this>
     */
    public function modelCatalog(): BelongsTo
    {
        return $this->belongsTo(ModelCatalog::class);
    }

    /**
     * Not yet in the catalog, not ignored, and still listed: what can be imported.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function available(Builder $query): void
    {
        $query->whereNull('model_catalog_id')->whereNull('ignored_at')->whereNull('missing_since');
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function linked(Builder $query): void
    {
        $query->whereNotNull('model_catalog_id');
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function ignored(Builder $query): void
    {
        $query->whereNotNull('ignored_at');
    }

    /**
     * No longer listed by its provider.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function missing(Builder $query): void
    {
        $query->whereNotNull('missing_since');
    }

    /**
     * First seen within the last `$days` days.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function recentlyAdded(Builder $query, int $days): void
    {
        $query->where('first_seen_at', '>=', now()->subDays($days));
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function ofKind(Builder $query, ProviderModelKind ...$kinds): void
    {
        $query->whereIn('kind', array_map(fn (ProviderModelKind $kind): string => $kind->value, $kinds));
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function forProvider(Builder $query, string ...$providers): void
    {
        $query->whereIn('provider', $providers);
    }

    /**
     * Whether the price on the row is what this provider itself lists, rather
     * than one borrowed from another provider for display.
     */
    public function hasReportedPricing(): bool
    {
        return isset($this->pricing['input'], $this->pricing['output']) && ! isset($this->enriched_from['pricing']);
    }

    /**
     * The status the dashboard shows: what an operator would do with the row
     * next. A model its provider stopped listing shows as gone even when the
     * catalog routes to it, since that is the one that needs attention.
     */
    public function status(int $newWindowDays): string
    {
        return match (true) {
            $this->missing_since !== null => 'missing',
            $this->model_catalog_id !== null => 'linked',
            $this->ignored_at !== null => 'ignored',
            $this->first_seen_at->gte(now()->subDays($newWindowDays)) => 'new',
            default => 'available',
        };
    }
}
