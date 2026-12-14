<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/**
 * Where one read of a provider's model list stands.
 */
enum ProviderModelSyncStatus: string
{
    /** Waiting for a queue worker. */
    case Queued = 'queued';

    /** Fetching and storing the list now. */
    case Running = 'running';

    /** The list was read and stored. */
    case Succeeded = 'succeeded';

    /** The provider could not be read; the staged models were left as they were. */
    case Failed = 'failed';

    /**
     * Still queued or running, so another sync of the provider would overlap it.
     */
    public function isActive(): bool
    {
        return $this === self::Queued || $this === self::Running;
    }
}
