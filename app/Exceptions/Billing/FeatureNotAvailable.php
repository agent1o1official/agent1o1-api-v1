<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Enums\Billing\Feature;
use App\Exceptions\ApiException;

/** Thrown when the workspace's plan doesn't include a feature. */
final class FeatureNotAvailable extends ApiException
{
    public function __construct(
        public readonly Feature $feature,
    ) {
        parent::__construct('Your plan does not include this feature. Upgrade to use it.');
    }

    /** Get the HTTP status: forbidden. */
    public function status(): int
    {
        return 403;
    }

    /**
     * Get which feature is missing.
     *
     * @return array{reason: string, feature: string}
     */
    public function errors(): array
    {
        return ['reason' => 'plan_required', 'feature' => $this->feature->value];
    }
}
