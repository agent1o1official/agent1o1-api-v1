<?php

declare(strict_types=1);

namespace App\Events\Runtime;

use App\Models\Runtime\Turn;
use Illuminate\Foundation\Events\Dispatchable;

/** A turn settled (completed, failed, cancelled) or paused for decisions; its host hears it to answer in its own place. */
final readonly class TurnFinished
{
    use Dispatchable;

    public function __construct(public Turn $turn) {}
}
