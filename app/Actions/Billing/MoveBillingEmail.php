<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Exceptions\Billing\PaymentGatewayFailed;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Payments\Stripe\StripeCustomers;

/** Send a workspace's billing emails to its owner once it has changed hands. */
final readonly class MoveBillingEmail
{
    /** Create a new action instance. */
    public function __construct(private StripeCustomers $customers) {}

    /**
     * Swap the previous owner's address at Stripe for the owner's; one somebody chose for billing stays.
     *
     * @throws PaymentGatewayFailed
     */
    public function handle(Workspace $workspace, User $previousOwner): void
    {
        $owner = $workspace->owner;

        if ($owner instanceof User && $owner->id !== $previousOwner->id) {
            $this->customers->replaceEmail($workspace, $previousOwner->email, $owner->email);
        }
    }
}
