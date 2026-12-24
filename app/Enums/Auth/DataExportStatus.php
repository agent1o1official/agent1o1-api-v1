<?php

declare(strict_types=1);

namespace App\Enums\Auth;

/** Where a data export stands: waiting or being built, ready to download, failed, or past its download window. */
enum DataExportStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';
    case Expired = 'expired';
}
