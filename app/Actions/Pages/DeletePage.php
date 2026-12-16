<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Pages\Page;
use Illuminate\Support\Facades\DB;

/** Delete a page, recording it. */
final readonly class DeletePage
{
    /** Create a new action instance. */
    public function __construct(private RecordAuditEvent $audit) {}

    /** Delete it. */
    public function handle(Page $page): void
    {
        DB::transaction(function () use ($page): void {
            $this->audit->handle($page->workspace, AuditAction::PageDeleted, $page, ['name' => $page->name]);
            $page->delete();
        });
    }
}
