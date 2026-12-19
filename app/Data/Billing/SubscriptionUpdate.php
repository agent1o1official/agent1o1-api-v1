<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use Carbon\CarbonImmutable;

/**
 * A gateway's latest view of a subscription, already in our words.
 *
 * ended is true when the gateway says it is over for good; card is read only for a starting trial.
 *
 * @phpstan-type SubscriptionAttributes array{gateway_id: string, gateway_customer_id: ?string, gateway_price: ?string, status: SubscriptionStatus, interval: ?BillingInterval, plan_id: ?string, trial_ends_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, current_period_starts_at: ?CarbonImmutable, current_period_ends_at: ?CarbonImmutable}
 */
final readonly class SubscriptionUpdate
{
    /**
     * @param  SubscriptionAttributes  $attributes
     */
    public function __construct(
        public PaymentGateway $gateway,
        public array $attributes,
        public ?string $workspaceId,
        public bool $ended = false,
        public ?PaymentCard $card = null,
    ) {}
}
