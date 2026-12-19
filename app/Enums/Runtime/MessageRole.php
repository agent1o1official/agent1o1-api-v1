<?php

declare(strict_types=1);

namespace App\Enums\Runtime;

/** Who wrote a session message. */
enum MessageRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
    case Recap = 'recap';
    case Decision = 'decision';
}
