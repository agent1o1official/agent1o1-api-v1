<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Enums\Billing\Feature;
use App\Enums\Pages\PageAccess;
use App\Models\Pages\Page;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\Request;

/** Find a page at its public link: one that is private, unpublished, switched off, in a suspended or deleted workspace or on a plan without public pages is simply not there. */
final readonly class PublicPages
{
    public function __construct(private PageAccessTokens $tokens) {}

    /** Find it, or answer 404 without saying why. */
    public function find(string $token): Page
    {
        $page = Page::query()->where('public_token', $token)->with(['workflow', 'workspace', 'creator', 'publisher'])->first();

        abort_if(! $page instanceof Page || ! $page->isPubliclyAvailable() || ! $page->workflow instanceof Workflow || $page->workflow->trashed() || ! $page->getRelation('workspace') instanceof Workspace || $page->workspace->isSuspended() || ! $this->planAllowsPublicPages($page), 404, 'This page is not available.');

        return $page;
    }

    /** Determine whether the workspace's plan still shares pages outside it; a page shared before a downgrade waits, unchanged, for an upgrade. */
    private function planAllowsPublicPages(Page $page): bool
    {
        return $page->workspace->currentPlan()?->hasFeature(Feature::PublicPages) ?? false;
    }

    /** Determine whether the visitor may use it: always, or after its password. */
    public function unlocked(Page $page, Request $request): bool
    {
        return $page->access !== PageAccess::Password || $this->tokens->allows($page, $request->header(PageAccessTokens::HEADER));
    }
}
