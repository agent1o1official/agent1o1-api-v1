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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * What a provider charges for a model, in dollars per million tokens, with optional cache and long-context rates.
 *
 * @property float $input_per_mtok
 * @property float $output_per_mtok
 * @property ?float $cache_read_per_mtok
 * @property ?float $cache_write_per_mtok
 * @property ?float $long_input_per_mtok
 * @property ?float $long_output_per_mtok
 * @property ModelPriceSource $source
 * @property ModelPriceStatus $status
 * @property ?CarbonImmutable $verified_at
 * @property ?CarbonImmutable $checked_at
 */
#[Fillable(['provider', 'model_id', 'input_per_mtok', 'output_per_mtok', 'cache_read_per_mtok', 'cache_write_per_mtok', 'long_context_threshold', 'long_input_per_mtok', 'long_output_per_mtok', 'source', 'status', 'verified_at', 'verified_by', 'checked_at', 'notes'])]
class ModelPrice extends Model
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
        'source' => 'estimate',
        'status' => 'unverified',
        'verified_at' => null,
        'verified_by' => null,
        'checked_at' => null,
        'notes' => null,
    ];

    /**
     * Get every version of the price, so a call can be billed at the price it ran under.
     *
     * @return HasMany<ModelPriceVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ModelPriceVersion::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_per_mtok' => 'float',
            'output_per_mtok' => 'float',
            'cache_read_per_mtok' => 'float',
            'cache_write_per_mtok' => 'float',
            'long_context_threshold' => 'integer',
            'long_input_per_mtok' => 'float',
            'long_output_per_mtok' => 'float',
            'source' => ModelPriceSource::class,
            'status' => ModelPriceStatus::class,
            'verified_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }
}
