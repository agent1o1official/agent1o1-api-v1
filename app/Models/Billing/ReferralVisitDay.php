<?php

declare(strict_types=1);

namespace App\Models\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * How many times a referral link was opened on one day: a count only, nothing about who opened it.
 *
 * @property string $referral_code_id
 * @property CarbonImmutable $day
 * @property int $visits
 */
#[Fillable(['referral_code_id', 'day', 'visits'])]
class ReferralVisitDay extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['day' => 'immutable_date', 'visits' => 'integer'];
    }
}
