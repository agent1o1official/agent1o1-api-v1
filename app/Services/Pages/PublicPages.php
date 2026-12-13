<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Enums\Pages\PageAccess;
use App\Models\Pages\Page;
use App\Models\Workflows\Workflow;
use Illuminate\Http\Request;

/** Find a page at its public link: one that is private, unpublished, switched off or in a suspended workspace is simply not there. */
final readonly class PublicPages
{
    public function __construct(private PageAccessTokens $tokens) {}

    /** Find it, or answer 404 without saying why. */
    public function find(string $token): Page
    {
        $page = Page::query()->where('public_token', $token)->with(['workflow', 'workspace', 'creator', 'publisher'])->first();

        abort_if(! $page instanceof Page || ! $page->isPubliclyAvailable() || ! $page->workflow instanceof Workflow || $page->workflow->trashed() || $page->workspace->isSuspended(), 404, 'This page is not available.');

        return $page;
    }

    /** Determine whether the visitor may use it: always, or after its password. */
    public function unlocked(Page $page, Request $request): bool
    {
        return $page->access !== PageAccess::Password || $this->tokens->allows($page, $request->header(PageAccessTokens::HEADER));
    }
}
