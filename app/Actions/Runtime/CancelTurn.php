<?php

declare(strict_types=1);

namespace App\Actions\Runtime;

use App\Exceptions\Runtime\TurnNotCancellable;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Loop\TurnLoop;

/** Stop a turn, and drop the turns waiting behind it. */
final readonly class CancelTurn
{
    public function __construct(private TurnLoop $loop) {}

    /**
     * Stop it.
     *
     * @throws TurnNotCancellable
     */
    public function handle(Turn $turn): Turn
    {
        return $this->loop->cancel($turn);
    }
}
