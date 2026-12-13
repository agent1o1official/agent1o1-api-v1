<?php

declare(strict_types=1);

namespace App\Enums\Templates;

use App\Enums\Workspaces\Permission;

/** What a template makes: a Playbook, an agent, or a page for a Playbook. */
enum TemplateType: string
{
    case Workflow = 'workflow';
    case Agent = 'agent';
    case Page = 'page';

    /** Get the permission a member needs to make one of these from a template. */
    public function createPermission(): Permission
    {
        return match ($this) {
            self::Workflow => Permission::WorkflowManage,
            self::Agent => Permission::AgentManage,
            self::Page => Permission::PageManage,
        };
    }
}
