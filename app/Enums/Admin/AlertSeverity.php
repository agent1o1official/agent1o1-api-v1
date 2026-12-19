<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/** How loud an alert is. */
enum AlertSeverity: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Critical = 'critical';
}
