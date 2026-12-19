<?php

declare(strict_types=1);

namespace App\Enums\Workflows;

/** What a builder message asks for: build edits the draft, ask only reads it. */
enum BuilderMessageMode: string
{
    case Build = 'build';
    case Ask = 'ask';
}
