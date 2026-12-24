<?php

declare(strict_types=1);

namespace App\Enums\Triggers;

/** How a webhook request proves it came from its sender. */
enum WebhookAuthentication: string
{
    case None = 'none';
    case HeaderToken = 'header_token';
    case Signature = 'signature';

    public const string DEFAULT_HEADER = 'X-Webhook-Token';
}
