<?php

declare(strict_types=1);

namespace App\Services\Ai\Catalog;

use App\Enums\Ai\PriceEnforcement;
use Laravel\Pulse\Facades\Pulse;

/** Decide whether a call on the platform's key may run on a model whose price isn't verified. */
final readonly class PriceGate
{
    public function __construct(
        private ModelPrices $prices,
    ) {}

    /** Determine whether the call may run; under warn it runs and is counted in Pulse. */
    public function allowsPlatformCall(string $provider, ?string $model): bool
    {
        $mode = PriceEnforcement::current();

        if ($mode === PriceEnforcement::Off || $model === null || $this->prices->for($provider, $model)?->status->isTrusted() === true) {
            return true;
        }

        Pulse::record('ai_untrusted_price_call', "{$provider}:{$model}")->count();

        return $mode !== PriceEnforcement::Enforce;
    }
}
