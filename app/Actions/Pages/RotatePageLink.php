<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Pages\Page;

/** Give a page a new link, breaking the old one. */
final readonly class RotatePageLink
{
    /** Create a new action instance. */
    public function __construct(private RecordAuditEvent $audit) {}

    /** Give it a new link. */
    public function handle(Page $page): Page
    {
        $page->forceFill(['public_token' => Page::newToken()])->save();
        $this->audit->handle($page->workspace, AuditAction::PageLinkRotated, $page, ['name' => $page->name]);

        return $page;
    }
}
