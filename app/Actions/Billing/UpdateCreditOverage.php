<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\Feature;
use App\Exceptions\Billing\BillingRequestRejected;
use App\Exceptions\Billing\FeatureNotAvailable;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\CreditOverage;

/** Turn a workspace's overage on or off, and set its limit. */
final readonly class UpdateCreditOverage
{
    public function __construct(
        private CreditOverage $overage,
    ) {}

    /**
     * Save the settings; overage can only be turned on where the plan offers it.
     *
     * @throws FeatureNotAvailable
     * @throws BillingRequestRejected
     */
    public function handle(Workspace $workspace, bool $enabled, ?int $limit, bool $changeLimit): void
    {
        if ($enabled && ! $this->overage->isOfferedTo($workspace)) {
            throw new FeatureNotAvailable(Feature::CreditOverage);
        }

        if ($enabled && ! $this->overage->isAvailableTo($workspace)) {
            throw new BillingRequestRejected('Overage needs a paid, active subscription to be billed to.', 409);
        }

        $workspace->forceFill(array_filter(
            ['credit_overage_enabled' => $enabled, 'credit_overage_limit' => $limit],
            fn (string $key): bool => $key === 'credit_overage_enabled' || $changeLimit,
            ARRAY_FILTER_USE_KEY,
        ))->save();
    }
}
