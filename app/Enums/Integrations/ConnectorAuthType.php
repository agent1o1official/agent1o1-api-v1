<?php

declare(strict_types=1);

namespace App\Enums\Integrations;

/** How an app's accounts are connected: OAuth, or a key, token or login typed in. */
enum ConnectorAuthType: string
{
    case OAuth2 = 'oauth2';
    case ApiKey = 'api_key';
    case BearerToken = 'bearer_token';
    case BasicAuth = 'basic_auth';
}
