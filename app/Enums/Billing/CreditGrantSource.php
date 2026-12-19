<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** Where a workspace's credits came from. */
enum CreditGrantSource: string
{
    case Plan = 'plan';
    case Free = 'free';
    case Trial = 'trial';
    case Topup = 'topup';
    case Rollover = 'rollover';
    case Promo = 'promo';
    case Referral = 'referral';
    case Admin = 'admin';

    /** Determine whether the credits belong to one usage period and lapse with it. */
    public function isAllowance(): bool
    {
        return in_array($this, [self::Plan, self::Free, self::Trial], true);
    }

    /** Get the spend order among grants expiring together: lower goes first, and paid top-ups always go last. */
    public function defaultPriority(): int
    {
        return match ($this) {
            self::Trial => 10,
            self::Free => 20,
            self::Rollover => 25,
            self::Plan => 30,
            self::Promo => 40,
            self::Referral => 50,
            self::Admin => 60,
            self::Topup => 90,
        };
    }

    /** Get the label people see. */
    public function label(): string
    {
        return ucfirst($this->value);
    }
}
