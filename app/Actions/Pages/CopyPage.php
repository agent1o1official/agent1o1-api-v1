<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Enums\Billing\PlanLimit;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Workflows\Workflow;
use App\Services\Billing\PlanLimits;
use App\Services\Pages\PageSchema;

/** Copy a page's draft layout onto a Playbook, in this workspace or another, binding its fields and outputs to that Playbook; sharing, history and version B stay behind. */
final readonly class CopyPage
{
    /** Create a new action instance. */
    public function __construct(private PageSchema $schema, private PlanLimits $limits) {}

    /** Copy it. */
    public function handle(Page $page, Workflow $workflow, User $creator, ?string $name = null): Page
    {
        $this->limits->assertCanCreate($workflow->workspace, PlanLimit::Pages);

        return Page::query()->create([
            'workspace_id' => $workflow->workspace_id,
            'workflow_id' => $workflow->id,
            'created_by' => $creator->id,
            'name' => filled($name) ? $name : $page->name,
            'description' => $page->description,
            'content' => $this->schema->bindToWorkflow($page->content, $workflow),
        ]);
    }
}
