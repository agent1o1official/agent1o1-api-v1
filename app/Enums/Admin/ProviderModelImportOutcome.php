<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/**
 * What an import did with one discovered model.
 */
enum ProviderModelImportOutcome: string
{
    /** A new (switched off) catalog entry was made, with this model as its route. */
    case Created = 'created';

    /** The model was added as a route of an existing catalog entry. */
    case Attached = 'attached';

    /** Left alone, with the reason why (already linked, not a chat model, ...). */
    case Skipped = 'skipped';

    /** The catalog refused it; the message says why. Other models still went in. */
    case Failed = 'failed';
}
