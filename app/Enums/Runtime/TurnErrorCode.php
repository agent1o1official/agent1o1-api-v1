<?php

declare(strict_types=1);

namespace App\Enums\Runtime;

/** Why a turn failed, when the reason is safe to show. */
enum TurnErrorCode: string
{
    case InsufficientCredits = 'insufficient_credits';
    case CostLimitReached = 'cost_limit_reached';
    case ModelUnavailable = 'model_unavailable';
    case ProviderBusy = 'provider_busy';
    case Stale = 'stale';
    case Unknown = 'unknown';
}
