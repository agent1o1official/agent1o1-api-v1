<?php

declare(strict_types=1);

namespace App\Actions\Triggers;

use App\Exceptions\Triggers\TriggerHasNoToken;
use App\Models\Triggers\Trigger;

/** Replace a webhook trigger's token; the old URL stops working at once. */
final readonly class RotateTriggerToken
{
    /**
     * Replace it.
     *
     * @throws TriggerHasNoToken
     */
    public function handle(Trigger $trigger): Trigger
    {
        throw_unless($trigger->type->usesToken(), TriggerHasNoToken::class);

        $trigger->forceFill(['token' => Trigger::generateToken()])->save();

        return $trigger;
    }
}
