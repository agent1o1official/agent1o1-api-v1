<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Ai\Tools\Pages\ListPagesTool;
use App\Ai\Tools\Pages\MakePageTool;
use App\Ai\Tools\Pages\PublishPageTool;
use App\Contracts\Runtime\ToolSource;
use App\Contracts\Runtime\WorksAcrossWorkspace;
use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Hosts\SessionHosts;

/** Offer the page tools to an assistant that works across the workspace, as far as its member's role reaches. */
final readonly class PageTools implements ToolSource
{
    /** Create a new tool source instance. */
    public function __construct(private SessionHosts $hosts) {}

    /** Get the tools for a turn. */
    public function tools(Turn $turn): array
    {
        $session = $turn->session;
        $user = $session->user;

        if (! $this->hosts->for($session) instanceof WorksAcrossWorkspace || ! $user instanceof User) {
            return [];
        }

        $role = $session->workspace->roleOf($user);

        return [
            ...($role?->has(Permission::PageView) === true ? [new ListPagesTool($session)] : []),
            ...($role?->has(Permission::PageManage) === true ? [new MakePageTool($session), new PublishPageTool($session)] : []),
        ];
    }
}
