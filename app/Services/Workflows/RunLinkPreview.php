<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Contracts\Channels\PreviewsLinks;
use App\Data\Channels\LinkPreview;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;

/** Preview a run's link: what ran and how it stands, never its error, which may hold what the chat shouldn't see. */
final readonly class RunLinkPreview implements PreviewsLinks
{
    /** Get the part of the path runs live under. */
    public function section(): string
    {
        return 'runs';
    }

    /** Preview one. */
    public function preview(Workspace $workspace, string $id): ?LinkPreview
    {
        $run = Run::query()->where('workspace_id', $workspace->id)->find($id);

        if (! $run instanceof Run) {
            return null;
        }

        $name = $run->workflow_id === null ? null : Workflow::withTrashed()->whereKey($run->workflow_id)->value('name');

        return new LinkPreview(is_string($name) ? $name : 'Run', 'Run · '.str_replace('_', ' ', $run->status->value).' · started '.($run->started_at ?? $run->created_at)?->diffForHumans());
    }
}
