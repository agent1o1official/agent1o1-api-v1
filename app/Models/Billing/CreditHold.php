<?php

declare(strict_types=1);

namespace App\Models\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Credits set aside for work going on now, so other work can't be started on them; removed when the work is charged.
 *
 * @property int $credits
 * @property CarbonImmutable $expires_at
 */
#[Fillable(['workspace_id', 'credits', 'expires_at'])]
class CreditHold extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credits' => 'integer',
            'expires_at' => 'datetime',
        ];
    }
}
