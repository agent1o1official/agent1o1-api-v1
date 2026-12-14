<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Models\Ai\ModelCatalog;
use Carbon\CarbonImmutable;
use Database\Factories\Admin\ProviderModelPriceChangeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A provider changed the list price of one staged model. See the migration.
 *
 * @property string $id
 * @property ?CarbonImmutable $created_at
 * @property string $provider_model_id
 * @property string $provider
 * @property string $model_id
 * @property ?string $model_catalog_id
 * @property array<string, mixed> $old_pricing
 * @property array<string, mixed> $new_pricing
 * @property float $change_ratio
 * @property CarbonImmutable $detected_at
 * @property ?CarbonImmutable $acknowledged_at
 * @property ?string $acknowledged_by
 */
#[Fillable(['provider_model_id', 'provider', 'model_id', 'model_catalog_id', 'old_pricing', 'new_pricing', 'change_ratio', 'detected_at', 'acknowledged_at', 'acknowledged_by'])]
class ProviderModelPriceChange extends Model
{
    /** @use HasFactory<ProviderModelPriceChangeFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_pricing' => 'array',
            'new_pricing' => 'array',
            'change_ratio' => 'float',
            'detected_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ProviderListing, $this>
     */
    public function providerModel(): BelongsTo
    {
        return $this->belongsTo(ProviderListing::class);
    }

    /**
     * @return BelongsTo<ModelCatalog, $this>
     */
    public function modelCatalog(): BelongsTo
    {
        return $this->belongsTo(ModelCatalog::class);
    }

    /**
     * The largest signed relative change between two price blocks' input and
     * output rates, or null when either is missing.
     *
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function ratio(?array $old, ?array $new): ?float
    {
        $largest = null;

        foreach (['input', 'output'] as $rate) {
            if (! isset($old[$rate], $new[$rate]) || ! is_numeric($old[$rate]) || ! is_numeric($new[$rate])) {
                return null;
            }

            $before = (float) $old[$rate];
            $after = (float) $new[$rate];

            if ($before === $after) {
                continue;
            }

            $change = $before === 0.0 ? 1.0 : ($after - $before) / $before;

            if ($largest === null || abs($change) > abs($largest)) {
                $largest = $change;
            }
        }

        return $largest;
    }
}
