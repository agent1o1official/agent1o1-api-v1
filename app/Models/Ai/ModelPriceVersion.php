<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Enums\Ai\ModelPriceSource;
use App\Enums\Ai\ModelPriceStatus;
use App\Services\Ai\Catalog\ModelPrices;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A model price as it was for a stretch of time; the current one has no end.
 *
 * @property ModelPriceSource $source
 * @property ModelPriceStatus $status
 * @property CarbonImmutable $effective_from
 * @property ?CarbonImmutable $effective_to
 */
#[Fillable(['model_price_id', 'provider', 'model_id', 'version', 'input_per_mtok', 'output_per_mtok', 'cache_read_per_mtok', 'cache_write_per_mtok', 'long_context_threshold', 'long_input_per_mtok', 'long_output_per_mtok', 'status', 'source', 'changed_by', 'effective_from', 'effective_to'])]
class ModelPriceVersion extends Model
{
    use HasUuids;

    /** Forget the cached price book whenever it changes. */
    #[Override]
    protected static function booted(): void
    {
        static::saved(ModelPrices::forget(...));
        static::deleted(ModelPrices::forget(...));
    }

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'cache_read_per_mtok' => null,
        'cache_write_per_mtok' => null,
        'long_context_threshold' => null,
        'long_input_per_mtok' => null,
        'long_output_per_mtok' => null,
        'changed_by' => null,
        'effective_to' => null,
    ];

    /**
     * Get the price it is a version of.
     *
     * @return BelongsTo<ModelPrice, $this>
     */
    public function modelPrice(): BelongsTo
    {
        return $this->belongsTo(ModelPrice::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'input_per_mtok' => 'float',
            'output_per_mtok' => 'float',
            'cache_read_per_mtok' => 'float',
            'cache_write_per_mtok' => 'float',
            'long_context_threshold' => 'integer',
            'long_input_per_mtok' => 'float',
            'long_output_per_mtok' => 'float',
            'source' => ModelPriceSource::class,
            'status' => ModelPriceStatus::class,
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
        ];
    }
}
