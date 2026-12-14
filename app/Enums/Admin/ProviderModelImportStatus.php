<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/**
 * Where one import of discovered models into the catalog stands.
 */
enum ProviderModelImportStatus: string
{
    /** Waiting for its queued chunks to start. */
    case Queued = 'queued';

    /** Working through its models. */
    case Running = 'running';

    /** Every model was created, attached or skipped. */
    case Succeeded = 'succeeded';

    /** Some models failed, others went in. */
    case PartiallyFailed = 'partially_failed';

    /** Every model that was not skipped failed. */
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return ! in_array($this, [self::Queued, self::Running], true);
    }
}
