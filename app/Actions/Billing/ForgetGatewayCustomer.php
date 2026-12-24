<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Notifications\SendNotification;
use App\Data\Billing\CustomerDeleted;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\SubscriptionCanceled;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Billing\Payments\Stripe\StripeCustomers;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Forget a customer record the gateway deleted.
 *
 * The next checkout then makes a new customer instead of reusing an id the
 * gateway no longer knows. Subscriptions still live at that gateway end now,
 * since the gateway ended them with the customer; the workspace keeps its
 * history.
 */
final readonly class ForgetGatewayCustomer
{
    public function __construct(
        private UsagePeriods $usagePeriods,
        private SendNotification $sendNotification,
    ) {}

    /** End the customer's live subscriptions and remove its record; an unknown customer is ignored. */
    public function handle(CustomerDeleted $event): void
    {
        $customer = BillingCustomer::query()
            ->where('gateway', $event->gateway)
            ->where('gateway_customer_id', $event->customerId)
            ->first();

        if ($customer === null) {
            return;
        }

        if ($customer->gateway === PaymentGateway::Stripe) {
            Cache::put(StripeCustomers::replacedCustomerKey($customer->workspace_id), $event->customerId, now()->addDays(2));
        }

        $ended = DB::transaction(function () use ($customer): int {
            $subscriptions = Subscription::query()
                ->where('workspace_id', $customer->workspace_id)
                ->where('gateway', $customer->gateway)
                ->whereIn('status', SubscriptionStatus::liveValues())
                ->lockForUpdate()
                ->get();

            foreach ($subscriptions as $subscription) {
                $subscription->forceFill(['status' => SubscriptionStatus::Canceled, 'ends_at' => now()])->save();
            }

            $customer->delete();

            return $subscriptions->count();
        });

        $workspace = Workspace::query()->find($customer->workspace_id);

        if ($workspace === null || $ended === 0) {
            return;
        }

        $this->usagePeriods->sync($workspace);
        $this->sendNotification->handle($workspace->ownersAndAdmins(), new SubscriptionCanceled($workspace));
    }
}
