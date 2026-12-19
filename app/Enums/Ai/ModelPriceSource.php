<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** Where a model price came from. */
enum ModelPriceSource: string
{
    case ProviderList = 'provider_list';
    case Contract = 'contract';
    case Estimate = 'estimate';
    case Config = 'config';
}
