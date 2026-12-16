<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Enums\Billing\PlanLimit;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Services\Billing\PlanLimits;

/** Copy a page's draft layout on the same Playbook; sharing, history and version B stay behind. */
final readonly class DuplicatePage
{
    /** Create a new action instance. */
    public function __construct(private PlanLimits $limits) {}

    /** Copy it. */
    public function handle(Page $page, User $creator): Page
    {
        $this->limits->assertCanCreate($page->workspace, PlanLimit::Pages);

        return Page::query()->create([
            'workspace_id' => $page->workspace_id,
            'workflow_id' => $page->workflow_id,
            'created_by' => $creator->id,
            'name' => "{$page->name} (copy)",
            'description' => $page->description,
            'content' => $page->content,
        ]);
    }
}
