<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Contracts\Channels\PreviewsLinks;
use App\Data\Channels\LinkPreview;
use App\Models\Agents\Agent;
use App\Models\Workspaces\Workspace;

/** Preview an agent's link: its name and what it does. */
final readonly class AgentLinkPreview implements PreviewsLinks
{
    /** Get the part of the path agents live under. */
    public function section(): string
    {
        return 'agents';
    }

    /** Preview one. */
    public function preview(Workspace $workspace, string $id): ?LinkPreview
    {
        $agent = Agent::query()->where('workspace_id', $workspace->id)->find($id);

        return $agent instanceof Agent ? new LinkPreview($agent->name, 'Agent', $agent->description) : null;
    }
}
