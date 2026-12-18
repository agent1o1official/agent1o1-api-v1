<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Billing\Plan;
use App\Models\Workspaces\Workspace;

/**
 * The next plan up for a workspace that ran low: the cheapest public plan above its own that gives more monthly credits.
 */
final readonly class UpgradeSuggestion
{
    /**
     * Get the suggested plan, or null when there is none higher.
     *
     * @return ?array{plan_id: string, slug: string, name: string, credits_monthly: int, price_monthly: ?int}
     */
    public function for(Workspace $workspace): ?array
    {
        $current = $workspace->currentPlan();

        if (! $current instanceof Plan) {
            return null;
        }

        $next = Plan::query()->where('is_active', true)->where('is_public', true)->whereNull('archived_at')
            ->where('tier', '>', $current->tier ?? 0)
            ->where('credits_monthly', '>', self::number($current->getAttribute('credits_monthly')))
            ->orderBy('tier')->orderBy('price_monthly')->first();

        return $next instanceof Plan ? [
            'plan_id' => $next->id,
            'slug' => self::text($next->getAttribute('slug')),
            'name' => self::text($next->getAttribute('name')),
            'credits_monthly' => self::number($next->getAttribute('credits_monthly')),
            'price_monthly' => $next->getAttribute('price_monthly') === null ? null : self::number($next->getAttribute('price_monthly')),
        ] : null;
    }

    /** Read a column as a whole number. */
    private static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** Read a column as text. */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
