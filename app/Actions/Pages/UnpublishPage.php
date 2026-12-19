<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Pages\Page;

/** Take a page offline; its draft stays. */
final readonly class UnpublishPage
{
    /** Create a new action instance. */
    public function __construct(private RecordAuditEvent $audit) {}

    /** Take it offline. */
    public function handle(Page $page): Page
    {
        $page->forceFill(['published_content' => null, 'published_variant_content' => null, 'published_at' => null])->save();
        $this->audit->handle($page->workspace, AuditAction::PageUnpublished, $page, ['name' => $page->name]);

        return $page;
    }
}
