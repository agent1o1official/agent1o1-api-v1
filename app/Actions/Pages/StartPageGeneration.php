<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Pages\PageChangeRefused;
use App\Jobs\Pages\GeneratePageJob;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageGeneration;
use App\Services\Billing\Credits\CreditGate;

/** Ask the AI to design a page's draft, or version B's; the design comes back as a proposal to apply. */
final readonly class StartPageGeneration
{
    /** Create a new action instance. */
    public function __construct(private CreditGate $credits) {}

    /**
     * Ask for it.
     *
     * @throws PageChangeRefused
     * @throws InsufficientCredits
     */
    public function handle(Page $page, User $user, string $prompt, string $variant = 'a', bool $keepTheme = true): PageGeneration
    {
        $this->credits->assertCanSpend($page->workspace);

        if ($variant === 'b' && $page->variant_content === null) {
            throw new PageChangeRefused('This page has no version B.', 409);
        }

        $generation = $page->generations()->create(['user_id' => $user->id, 'prompt' => trim($prompt), 'variant' => $variant, 'keep_theme' => $keepTheme]);
        dispatch(new GeneratePageJob($generation->id));

        return $generation->refresh();
    }
}
