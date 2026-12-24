<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** Where a model's calls run: chosen automatically, on one of the platform's routes, or on the workspace's own key. */
enum ModelSourceKind: string
{
    case Automatic = 'automatic';
    case Platform = 'platform';
    case OwnKey = 'own_key';
}
