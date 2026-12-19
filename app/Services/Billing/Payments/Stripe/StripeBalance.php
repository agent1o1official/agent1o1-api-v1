<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Stripe;

use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Workspaces\Workspace;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/** Put money towards a workspace's next Stripe invoices, or take it back; no money leaves the business. */
final readonly class StripeBalance
{
    public function __construct(private StripeClient $stripe) {}

    /**
     * Add cents to the balance, or take them off when negative, once per key; null when the workspace has never paid through Stripe.
     *
     * @throws PaymentGatewayFailed
     */
    public function add(Workspace $workspace, int $cents, string $description, string $key): ?string
    {
        $customer = $workspace->billingCustomerId(PaymentGateway::Stripe);

        if ($customer === null) {
            return null;
        }

        try {
            return $this->stripe->customers->createBalanceTransaction($customer, ['amount' => -$cents, 'currency' => mb_strtolower(config()->string('payments.currency')), 'description' => $description], ['idempotency_key' => $key])->id;
        } catch (ApiErrorException $exception) {
            throw new PaymentGatewayFailed(PaymentGateway::Stripe, $exception->getMessage(), $exception);
        }
    }
}
