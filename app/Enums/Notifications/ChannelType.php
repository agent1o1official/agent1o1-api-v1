<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

/** Where a workspace notification channel posts: a signed webhook, Slack or Discord. */
enum ChannelType: string
{
    case Webhook = 'webhook';
    case Slack = 'slack';
    case Discord = 'discord';
}
