<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use App\Enums\Billing\PaymentGateway;
use App\Services\Billing\Payments\PaymentManager;

/** Check at least one payment gateway is set up to take money. */
final readonly class PaymentsCheck implements HealthCheck
{
    public function __construct(private PaymentManager $payments) {}

    /** Get the check's name. */
    public function name(): string
    {
        return 'payments';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $available = $this->payments->available();

        return $available === []
            ? ['status' => app()->isProduction() ? self::DOWN : self::SKIPPED, 'message' => 'No payment gateway is set up.']
            : ['status' => self::HEALTHY, 'message' => 'Payments can be taken.', 'details' => ['gateways' => array_map(fn (PaymentGateway $gateway): string => $gateway->value, $available)]];
    }
}
