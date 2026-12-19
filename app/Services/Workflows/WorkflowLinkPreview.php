<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Contracts\Channels\PreviewsLinks;
use App\Data\Channels\LinkPreview;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;

/** Preview a Playbook's link: its name, whether it is published, and how its last run went. */
final readonly class WorkflowLinkPreview implements PreviewsLinks
{
    /** Get the part of the path Playbooks live under. */
    public function section(): string
    {
        return 'workflows';
    }

    /** Preview one. */
    public function preview(Workspace $workspace, string $id): ?LinkPreview
    {
        $workflow = Workflow::query()->where('workspace_id', $workspace->id)->find($id);

        if (! $workflow instanceof Workflow) {
            return null;
        }

        $last = Run::query()->where('workflow_id', $workflow->id)->whereNull('parent_run_id')->latest()->first();

        return new LinkPreview($workflow->name, 'Playbook · '.($workflow->isPublished() ? 'Published' : 'Draft').($last instanceof Run ? ' · last run '.str_replace('_', ' ', $last->status->value).' '.$last->created_at?->diffForHumans() : ''), $workflow->description);
    }
}
