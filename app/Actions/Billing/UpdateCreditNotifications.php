<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Workspaces\Workspace;

/** Change when owners and admins hear about credit usage. */
final readonly class UpdateCreditNotifications
{
    /**
     * Save the settings; null thresholds go back to the defaults, and given ones are sorted.
     *
     * @param  ?list<int>  $thresholds
     */
    public function handle(Workspace $workspace, ?bool $outOfCreditsEnabled, ?array $thresholds, bool $changeThresholds): void
    {
        if ($outOfCreditsEnabled !== null) {
            $workspace->out_of_credits_notification_enabled = $outOfCreditsEnabled;
        }

        if ($changeThresholds) {
            if ($thresholds !== null) {
                $thresholds = array_values(array_unique($thresholds));
                sort($thresholds);
            }

            $workspace->credit_usage_notification_thresholds = $thresholds;
        }

        $workspace->save();
    }
}
