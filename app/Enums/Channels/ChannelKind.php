<?php

declare(strict_types=1);

namespace App\Enums\Channels;

/** A messaging service people reach the workspace through. */
enum ChannelKind: string
{
    case Telegram = 'telegram';
    case WhatsApp = 'whatsapp';
    case Slack = 'slack';
    case Teams = 'teams';
    case Discord = 'discord';
    case Email = 'email';
    case Sms = 'sms';
    case Web = 'web';

    /** Get its name for people. */
    public function label(): string
    {
        return match ($this) {
            self::Telegram => 'Telegram',
            self::WhatsApp => 'WhatsApp',
            self::Slack => 'Slack',
            self::Teams => 'Microsoft Teams',
            self::Discord => 'Discord',
            self::Email => 'Email',
            self::Sms => 'SMS',
            self::Web => 'Chat page',
        };
    }
}
