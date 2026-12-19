<?php

declare(strict_types=1);

namespace App\Enums\Admin;

use Carbon\CarbonInterface;

/** How often an operations task comes round. */
enum TaskCadence: string
{
    case Once = 'once';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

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
