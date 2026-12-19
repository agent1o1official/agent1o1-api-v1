<?php

declare(strict_types=1);

namespace App\Enums\Triggers;

/** What became of an event a provider pushed. */
enum ProviderEventStatus: string
{
    case Received = 'received';
    case Routed = 'routed';
    case Dropped = 'dropped';
    case Failed = 'failed';
}
