<?php

declare(strict_types=1);

namespace App\Enums\Integrations;

/** Whether a node category is built in, or one app's. */
enum NodeCategoryKind: string
{
    case Core = 'core';
    case App = 'app';
}
