<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** Where a subscription stands, the same words for every gateway. */
enum SubscriptionStatus: string
{
    /** Created at the gateway, first payment not yet authorised. */
    case Incomplete = 'incomplete';

    /** The first payment was never completed and the gateway gave up. */
    case IncompleteExpired = 'incomplete_expired';

    case Trialing = 'trialing';
    case Active = 'active';

    /** A renewal charge failed and the gateway is retrying. */
    case PastDue = 'past_due';

    /** Retries exhausted without the subscription being canceled. */
    case Unpaid = 'unpaid';

    case Paused = 'paused';
    case Canceled = 'canceled';

    /**
     * Get the statuses that entitle a workspace to its plan.
     *
     * Past due is left out: no grace period on a failed charge, because every run costs real model spend.
     *
     * @return list<self>
     */
    public static function entitling(): array
    {
        return [self::Trialing, self::Active];
    }

    /**
     * Get the values of the entitling statuses.
     *
     * @return list<string>
     */
    public static function entitlingValues(): array
    {
        return array_map(fn (self $status): string => $status->value, self::entitling());
    }

    /**
     * Get the statuses of a subscription that may still bill again.
     *
     * Used to stop a workspace opening a second subscription on another gateway.
     *
     * @return list<self>
     */
    public static function live(): array
    {
        return [self::Incomplete, self::Trialing, self::Active, self::PastDue, self::Unpaid, self::Paused];
    }

    /**
     * Get the values of the live statuses.
     *
     * @return list<string>
     */
    public static function liveValues(): array
    {
        return array_map(fn (self $status): string => $status->value, self::live());
    }

    /** Get the label people see. */
    public function label(): string
    {
        return match ($this) {
            self::Incomplete => 'Incomplete',
            self::IncompleteExpired => 'Expired',
            self::Trialing => 'Trialing',
            self::Active => 'Active',
            self::PastDue => 'Past due',
            self::Unpaid => 'Unpaid',
            self::Paused => 'Paused',
            self::Canceled => 'Canceled',
        };
    }
}
