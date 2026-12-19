<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\ForecastKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * One forecast value as it was made, with what really happened once its day has passed, so forecasts can be judged on their record.
 *
 * @property ForecastKind $kind
 * @property CarbonImmutable $made_on
 * @property CarbonImmutable $target_date
 * @property int $value
 * @property ?int $actual
 */
#[Fillable(['kind', 'made_on', 'target_date', 'value', 'actual'])]
class Forecast extends Model
{
    use HasUuids;
    use MassPrunable;

    /**
     * Get the forecasts old enough to delete.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->whereDate('target_date', '<', now()->subYear()->toDateString());
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => ForecastKind::class, 'made_on' => 'date', 'target_date' => 'date', 'value' => 'integer', 'actual' => 'integer'];
    }
}
