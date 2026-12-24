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

    /** Get the cache key noting the deleted customer a workspace's next one replaces. */
    public static function replacedCustomerKey(string $workspaceId): string
    {
        return "billing:stripe-customer-replaced:{$workspaceId}";
    }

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

            // Stripe replays an idempotency key for a day, which would hand back a customer deleted since.
            $replaced = Cache::get(self::replacedCustomerKey($workspace->id));

            try {
                $customer = $this->stripe->customers->create(array_filter([
                    'name' => $workspace->name,
                    'email' => $workspace->owner?->email,
                    'metadata' => ['workspace_id' => $workspace->id],
                ]), ['idempotency_key' => "workspace-customer:{$workspace->id}".(is_string($replaced) ? ":after:{$replaced}" : '')]);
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

    /**
     * Change the address Stripe sends the workspace's billing emails to, when it is still the one given.
     *
     * @throws PaymentGatewayFailed
     */
    public function replaceEmail(Workspace $workspace, string $from, string $to): void
    {
        $customerId = $workspace->billingCustomerId(PaymentGateway::Stripe);

        if ($customerId === null) {
            return;
        }

        try {
            $email = $this->stripe->customers->retrieve($customerId)->toArray()['email'] ?? null;

            if (is_string($email) && strcasecmp($email, $from) === 0) {
                $this->stripe->customers->update($customerId, ['email' => $to]);
            }
        } catch (ApiErrorException $exception) {
            throw new PaymentGatewayFailed(PaymentGateway::Stripe, $exception->getMessage(), $exception);
        }
    }
}
