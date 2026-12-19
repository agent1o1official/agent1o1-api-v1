<?php

declare(strict_types=1);

namespace App\Enums\Integrations;

/** Who can use a connected account: the whole workspace, or only the person who connected it. */
enum ConnectorCredentialScope: string
{
    case Team = 'team';
    case Personal = 'personal';
}
