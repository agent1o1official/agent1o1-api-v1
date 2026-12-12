<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Data\Billing\SubscriptionUpdate;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\UsagePeriods;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Mirror a gateway's news about a subscription, and keep the workspace's credits on its plan and cycle. */
final readonly class ApplySubscriptionUpdate
{
    public function __construct(
        private UsagePeriods $usagePeriods,
    ) {}

    /** Save the subscription as the gateway sees it; an update for an unknown workspace is logged and skipped. */
    public function handle(SubscriptionUpdate $update): ?Subscription
    {
        $gatewayId = $update->attributes['gateway_id'];
        $existing = Subscription::query()->where('gateway', $update->gateway)->where('gateway_id', $gatewayId)->first();
        $workspace = $existing->workspace ?? $this->findWorkspace($update);

        if ($workspace === null) {
            Log::warning('Billing webhook for an unknown subscription', ['gateway' => $update->gateway->value, 'subscription' => $gatewayId]);

            return null;
        }

        $subscription = DB::transaction(function () use ($update, $workspace, $gatewayId): Subscription {
            $customerId = $update->attributes['gateway_customer_id'];

            if ($customerId !== null) {
                BillingCustomer::query()->firstOrCreate(
                    ['workspace_id' => $workspace->id, 'gateway' => $update->gateway],
                    ['gateway_customer_id' => $customerId],
                );
            }

            $subscription = Subscription::query()->where('gateway', $update->gateway)->where('gateway_id', $gatewayId)->lockForUpdate()->first()
                ?? new Subscription(['workspace_id' => $workspace->id, 'gateway' => $update->gateway]);

            $attributes = array_filter($update->attributes, fn (mixed $value, string $key): bool => $value !== null || $key === 'ends_at', ARRAY_FILTER_USE_BOTH);

            $subscription->forceFill($attributes)->save();

            return $subscription;
        });

        $this->usagePeriods->sync(Workspace::query()->findOrFail($workspace->id));

        return $subscription;
    }

    /** Find the workspace from the id our checkout stamped on the subscription, or from its gateway customer. */
    private function findWorkspace(SubscriptionUpdate $update): ?Workspace
    {
        $workspace = $update->workspaceId === null ? null : Workspace::query()->find($update->workspaceId);
        $customerId = $update->attributes['gateway_customer_id'];

        if ($workspace !== null || $customerId === null) {
            return $workspace;
        }

        return BillingCustomer::query()->where('gateway', $update->gateway)->where('gateway_customer_id', $customerId)->first()?->workspace;
    }
}
