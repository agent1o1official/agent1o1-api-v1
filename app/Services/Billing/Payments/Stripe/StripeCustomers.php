<?php

declare(strict_types=1);

namespace App\Services\Billing\Payments\Stripe;

use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Billing\BillingCustomer;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Facades\Cache;
use LogicException;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/** Keep one Stripe customer per workspace. */
final readonly class StripeCustomers
{
    public function __construct(
        private StripeClient $stripe,
    ) {}

    /**
     * Get the workspace's Stripe customer, creating it the first time.
     *
     * Locked per workspace and created with an idempotency key, so two checkouts at once never make two customers.
     *
     * @throws PaymentGatewayFailed
     */
    public function createOrGet(Workspace $workspace): string
    {
        $existing = $workspace->billingCustomerId(PaymentGateway::Stripe);

        if ($existing !== null) {
            return $existing;
        }

        $customerId = Cache::lock("billing:stripe-customer:{$workspace->id}", 30)->block(15, function () use ($workspace): string {
            $existing = $workspace->billingCustomerId(PaymentGateway::Stripe);

            if ($existing !== null) {
                return $existing;
            }

            try {
                $customer = $this->stripe->customers->create(array_filter([
                    'name' => $workspace->name,
                    'email' => $workspace->owner?->email,
                    'metadata' => ['workspace_id' => $workspace->id],
                ]), ['idempotency_key' => "workspace-customer:{$workspace->id}"]);
            } catch (ApiErrorException $exception) {
                throw new PaymentGatewayFailed(PaymentGateway::Stripe, $exception->getMessage(), $exception);
            }

            BillingCustomer::query()->firstOrCreate(
                ['workspace_id' => $workspace->id, 'gateway' => PaymentGateway::Stripe],
                ['gateway_customer_id' => $customer->id],
            );

            return $customer->id;
        });

        return is_string($customerId) ? $customerId : throw new LogicException('The Stripe customer lock returned no id.');
    }
}
