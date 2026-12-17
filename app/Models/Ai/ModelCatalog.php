<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Concerns\TracksAdminEdits;
use App\Enums\Ai\ModelEffort;
use App\Enums\Ai\ModelSpeed;
use App\Models\Billing\Plan;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A model people can pick, such as Claude Sonnet 5, and the provider routes that can run it.
 *
 * A retired model can hand over to a replacement, which then serves it.
 *
 * @property ?array<string, mixed> $capabilities
 * @property ?list<string> $strengths
 * @property ?ModelSpeed $speed
 * @property ?CarbonImmutable $retires_at
 */
#[Fillable(['slug', 'display_name', 'brand', 'description', 'capabilities', 'strengths', 'speed', 'cost_tier', 'is_active', 'is_internal', 'sort_order', 'retires_at', 'replacement_slug', 'min_plan_id'])]
#[Table(name: 'model_catalog')]
class ModelCatalog extends Model
{
    use HasUuids, TracksAdminEdits;

    /** Forget the cached provider chains whenever it changes. */
    #[Override]
    protected static function booted(): void
    {
        static::saved(ModelCatalogResolver::forgetAll(...));
        static::deleted(ModelCatalogResolver::forgetAll(...));
    }

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'description' => null,
        'capabilities' => null,
        'strengths' => null,
        'speed' => null,
        'cost_tier' => null,
        'is_active' => true,
        'is_internal' => false,
        'sort_order' => 0,
        'retires_at' => null,
        'replacement_slug' => null,
        'min_plan_id' => null,
    ];

    /**
     * Get the routes that can run it, first choice first.
     *
     * @return HasMany<ModelRoute, $this>
     */
    public function routes(): HasMany
    {
        return $this->hasMany(ModelRoute::class)->orderBy('priority');
    }

    /**
     * Get the cheapest plan that may use it; none means every plan.
     *
     * @return BelongsTo<Plan, $this>
     */
    public function minPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'min_plan_id');
    }

    /** Determine whether it is switched off or past its retirement date. */
    public function isRetired(): bool
    {
        return ! $this->is_active || ($this->retires_at !== null && $this->retires_at->isPast());
    }

    /** Determine whether its replacement now serves it. */
    public function hasHandedOver(): bool
    {
        return $this->isRetired() && filled($this->replacement_slug);
    }

    /**
     * Get the effort levels it can be set to; none when it can't.
     *
     * @return list<ModelEffort>
     */
    public function efforts(): array
    {
        $levels = $this->capabilities['effort'] ?? null;

        return array_values(array_filter(ModelEffort::cases(), fn (ModelEffort $effort): bool => is_array($levels) && in_array($effort->value, $levels, true)));
    }

    /** Get its context window in tokens, when known. */
    public function contextWindow(): ?int
    {
        $window = $this->capabilities['context_window'] ?? null;

        return is_numeric($window) && $window > 0 ? (int) $window : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'strengths' => 'array',
            'speed' => ModelSpeed::class,
            'cost_tier' => 'integer',
            'is_active' => 'boolean',
            'is_internal' => 'boolean',
            'sort_order' => 'integer',
            'retires_at' => 'datetime',
        ];
    }
}
