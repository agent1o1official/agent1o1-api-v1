<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One day's revenue as it stood that night, kept so history survives later price changes.
 *
 * @property CarbonImmutable $date
 * @property int $mrr_cents
 */
#[Fillable(['date', 'currency', 'mrr_cents', 'paying_subscriptions', 'trialing_subscriptions', 'new_mrr_cents', 'churned_mrr_cents', 'one_time_cents'])]
class RevenueDailySnapshot extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date' => 'date', 'mrr_cents' => 'integer', 'paying_subscriptions' => 'integer', 'trialing_subscriptions' => 'integer', 'new_mrr_cents' => 'integer', 'churned_mrr_cents' => 'integer', 'one_time_cents' => 'integer'];
    }
}
