<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use App\Enums\Notifications\NotificationType;
use App\Models\Auth\DataExport;
use App\Notifications\AppNotification;

/** Tell someone the data they asked for can be downloaded. */
final class DataExportReady extends AppNotification
{
    public function __construct(DataExport $export)
    {
        parent::__construct(
            type: NotificationType::DataExportReady,
            title: 'Your data is ready to download',
            body: 'You asked for a copy of your data. Download it before '.($export->expires_at?->toFormattedDateString() ?? 'it expires').'; after that the file is deleted.',
            data: ['data_export_id' => $export->id],
        );
    }
}
