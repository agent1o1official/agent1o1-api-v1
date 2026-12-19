<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** Kinds of action Orb treats specially: some always need the member's decision, and some are never allowed at all. */
enum ActionCategory: string
{
    case Payment = 'payment';
    case Purchase = 'purchase';
    case Deletion = 'deletion';
    case AccountCreation = 'account_creation';
    case Trading = 'trading';
    case MoneyTransfer = 'money_transfer';

    /** Determine whether Orb never takes this kind of action, even when asked. */
    public function isNeverAllowed(): bool
    {
        return in_array($this, [self::Trading, self::MoneyTransfer], true);
    }

    /** Get how the member is told about it. */
    public function label(): string
    {
        return match ($this) {
            self::Payment => 'payments',
            self::Purchase => 'purchases',
            self::Deletion => 'deletions',
            self::AccountCreation => 'creating accounts',
            self::Trading => 'trading securities',
            self::MoneyTransfer => 'moving money between bank accounts',
        };
    }
}
