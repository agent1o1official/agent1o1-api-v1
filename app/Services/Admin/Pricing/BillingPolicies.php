<?php

declare(strict_types=1);

namespace App\Services\Admin\Pricing;

use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Billing\BillingSettings;

/** Super admins' switches for billing intervals and the free credit, trial and spend guard rules, each change audited with a reason. */
final readonly class BillingPolicies
{
    public function __construct(private BillingSettings $settings, private AdminAudit $audit) {}

    /**
     * Get which intervals are on sale.
     *
     * @return array<string, mixed>
     */
    public function intervals(): array
    {
        return $this->settings->current('billing.intervals.');
    }

    /**
     * Get the credit policy and guard rail settings.
     *
     * @return array<string, mixed>
     */
    public function creditPolicies(): array
    {
        return [
            'free_credits' => $this->settings->current('billing.free_credits.'),
            'trials' => $this->settings->current('billing.trials.'),
            'abuse' => $this->settings->current('billing.abuse.'),
            'guardrails' => $this->settings->current('billing.guardrails.'),
        ];
    }

    /**
     * Change settings under a prefix.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(SuperAdmin $actor, string $prefix, array $values, string $action, string $reason): void
    {
        $keyed = [];

        foreach ($values as $name => $value) {
            $keyed["{$prefix}{$name}"] = $value;
        }

        $before = $this->settings->set($keyed);
        $this->audit->record($actor, $action, null, $before, array_intersect_key($keyed, $before), $reason);
    }
}
