<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Services\Ai\Catalog\ModelCatalogResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One way to run a catalogue model: a Laravel AI provider and that provider's model id.
 *
 * Enabled routes are tried in priority order, so a failing provider falls over to the next.
 *
 * @property ?array<string, mixed> $options
 * @property ?CarbonImmutable $last_failed_at
 * @property ?CarbonImmutable $last_checked_at
 * @property-read ModelCatalog $modelCatalog
 */
#[Fillable(['model_catalog_id', 'execution_provider', 'execution_model_id', 'member_label', 'member_selectable', 'priority', 'is_enabled', 'options'])]
class ModelRoute extends Model
{
    use HasUuids;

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
        'member_label' => null,
        'member_selectable' => true,
        'priority' => 0,
        'is_enabled' => true,
        'options' => null,
        'failure_count' => 0,
        'last_failed_at' => null,
        'last_checked_at' => null,
        'last_check_ok' => null,
        'last_check_latency_ms' => null,
        'last_check_message' => null,
    ];

    /**
     * Get the catalogue model it runs.
     *
     * @return BelongsTo<ModelCatalog, $this>
     */
    public function modelCatalog(): BelongsTo
    {
        return $this->belongsTo(ModelCatalog::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'member_selectable' => 'boolean',
            'priority' => 'integer',
            'is_enabled' => 'boolean',
            'options' => 'array',
            'failure_count' => 'integer',
            'last_failed_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'last_check_ok' => 'boolean',
            'last_check_latency_ms' => 'integer',
        ];
    }
}
