<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Services\Ai\Routing\ProviderPauses;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * An admin's pause of one AI provider: calls on the platform's key for it stop until it is lifted.
 *
 * @property CarbonImmutable $paused_at
 */
#[Fillable(['provider', 'reason', 'paused_at'])]
class AiProviderPause extends Model
{
    use HasUuids;

    /** Forget the cached pauses whenever they change. */
    #[Override]
    protected static function booted(): void
    {
        static::saved(ProviderPauses::forget(...));
        static::deleted(ProviderPauses::forget(...));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['paused_at' => 'datetime'];
    }
}
