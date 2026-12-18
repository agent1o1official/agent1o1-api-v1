<?php

declare(strict_types=1);

namespace App\Data\Billing;

/** Where a referral link's visitor came from, as their browser reported it. */
final readonly class ReferralVisitDetails
{
    /**
     * Create a new data instance.
     */
    public function __construct(
        public ?string $visitorId = null,
        public ?string $landingUrl = null,
        public ?string $referrerUrl = null,
        public ?string $utmSource = null,
        public ?string $utmMedium = null,
        public ?string $utmCampaign = null,
        public ?string $ip = null,
    ) {}
}
