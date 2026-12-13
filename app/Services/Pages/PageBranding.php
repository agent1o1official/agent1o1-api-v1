<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Enums\Billing\Feature;
use App\Models\Pages\Page;

/**
 * The "Made with Agent1o1" badge at the foot of a page: the theme holds the owner's choice, but only a plan that removes branding can hide it, so a downgrade brings it back.
 *
 * The badge links to signup, tagged with the page it came from.
 *
 * @phpstan-type Branding array{show: bool, url: ?string}
 */
final readonly class PageBranding
{
    /** Determine whether the workspace's plan lets its pages hide the badge. */
    public function canRemove(Page $page): bool
    {
        return $page->workspace->currentPlan()?->hasFeature(Feature::RemoveBranding) ?? false;
    }

    /**
     * Get the badge as a visitor's page renders it.
     *
     * @param  array{theme?: array<string, mixed>}  $content
     *
     * @return Branding
     */
    public function for(Page $page, array $content): array
    {
        $show = ($content['theme']['show_branding'] ?? true) !== false || ! $this->canRemove($page);

        return ['show' => $show, 'url' => $show ? $this->url($page) : null];
    }

    /** Get the signup link, tagged with the page. */
    public function url(Page $page): string
    {
        return rtrim(config()->string('app.frontend_url'), '/').'/signup?'.http_build_query([
            'utm_source' => 'page_badge',
            'utm_medium' => 'referral',
            'utm_campaign' => 'page',
            'utm_content' => $page->id,
        ]);
    }
}
