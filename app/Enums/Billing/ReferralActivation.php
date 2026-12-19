<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** What work counts towards activating a referral: any charged work, playbook steps, or chat replies from Orb and agents. */
enum ReferralActivation: string
{
    case Any = 'any';
    case Playbooks = 'playbooks';
    case Chats = 'chats';

    /**
     * Get the kinds of charged work that count, by their morph names; null when any counts.
     *
     * @return ?list<string>
     */
    public function sources(): ?array
    {
        return match ($this) {
            self::Any => null,
            self::Playbooks => ['node_run'],
            self::Chats => ['runtime_turn'],
        };
    }
}
