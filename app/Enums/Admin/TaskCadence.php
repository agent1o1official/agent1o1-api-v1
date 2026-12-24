<?php

declare(strict_types=1);

namespace App\Enums\Admin;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** How often an operations task comes round. */
enum TaskCadence: string
{
    case Once = 'once';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    /** Get when the period a moment falls in began; a one-off task's period begins when it was added. */
    public function periodStart(CarbonInterface $at, CarbonInterface $added): CarbonImmutable
    {
        return CarbonImmutable::instance(match ($this) {
            self::Once => $added,
            self::Daily => $at->copy()->startOfDay(),
            self::Weekly => $at->copy()->startOfWeek(),
            self::Monthly => $at->copy()->startOfMonth(),
        });
    }

    /** Get the period a moment falls in, which a completion covers. */
    public function period(CarbonInterface $at): string
    {
        return match ($this) {
            self::Once => 'once',
            self::Daily => $at->format('Y-m-d'),
            self::Weekly => $at->format('o-\WW'),
            self::Monthly => $at->format('Y-m'),
        };
    }
}
