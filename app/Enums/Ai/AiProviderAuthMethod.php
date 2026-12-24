<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** How an AI provider key was added: pasted, or a one-click connection whose token renews itself. */
enum AiProviderAuthMethod: string
{
    case ApiKey = 'api_key';
    case OAuth = 'oauth';
}
