<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/** Where an alert event is: still firing, seen by someone, or over. */
enum AlertStatus: string
{
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    case Resolved = 'resolved';
}
