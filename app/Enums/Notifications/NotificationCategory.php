<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

/** A group of notifications people switch on and off together. */
enum NotificationCategory: string
{
    case Workspace = 'workspace';
    case Runs = 'runs';
    case Triggers = 'triggers';
    case Connections = 'connections';
    case Agents = 'agents';
    case Billing = 'billing';
    case Assistant = 'assistant';
    case Referrals = 'referrals';
    case Security = 'security';
    case ProductUpdates = 'product_updates';

    public const string PREFERENCE_PREFIX = 'category:';

    /** Get the label people see. */
    public function label(): string
    {
        return match ($this) {
            self::Workspace => 'Workspace & members',
            self::Runs => 'Runs & approvals',
            self::Triggers => 'Triggers',
            self::Connections => 'Connections & AI',
            self::Agents => 'Agents',
            self::Billing => 'Billing & credits',
            self::Assistant => 'Assistant',
            self::Referrals => 'Referrals',
            self::Security => 'Security',
            self::ProductUpdates => 'Product updates',
        };
    }

    /** Get what the category covers. */
    public function description(): string
    {
        return match ($this) {
            self::Workspace => 'People joining, leaving or changing roles in the workspace.',
            self::Runs => 'Failed runs, approvals and workflow changes waiting for review.',
            self::Triggers => 'Triggers that were switched off and need attention.',
            self::Connections => 'App connections, AI provider keys and chat or webhook channels.',
            self::Agents => 'Agent approvals, evaluations and reflections.',
            self::Billing => 'Payments, subscriptions, trials and credit usage.',
            self::Assistant => "Your assistant's reports, meeting briefs and follow-up reminders.",
            self::Referrals => 'People joining with your link and the rewards you earn.',
            self::Security => "Sign-ins and changes to your account. These can't be switched off.",
            self::ProductUpdates => 'News, tips and announcements from the team.',
        };
    }

    /** Get the icon it is shown with. */
    public function icon(): string
    {
        return match ($this) {
            self::Workspace => 'users',
            self::Runs => 'play',
            self::Triggers => 'zap',
            self::Connections => 'plug',
            self::Agents => 'bot',
            self::Billing => 'credit-card',
            self::Assistant => 'sparkles',
            self::Referrals => 'gift',
            self::Security => 'shield',
            self::ProductUpdates => 'megaphone',
        };
    }

    /** Get the key a preference for the whole category is stored under. */
    public function preferenceKey(): string
    {
        return self::PREFERENCE_PREFIX.$this->value;
    }

    /** Find the category a preference key is for. */
    public static function fromPreferenceKey(string $key): ?self
    {
        return str_starts_with($key, self::PREFERENCE_PREFIX) ? self::tryFrom(substr($key, strlen(self::PREFERENCE_PREFIX))) : null;
    }
}
