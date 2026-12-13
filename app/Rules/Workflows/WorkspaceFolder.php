<?php

declare(strict_types=1);

namespace App\Rules\Workflows;

use App\Enums\Workflows\FolderType;
use App\Models\Workspaces\Workspace;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** The rule that a folder is one of the workspace's, of the right kind. */
final class WorkspaceFolder
{
    /** Get the rule. */
    public static function of(mixed $workspace, FolderType $type): Exists
    {
        return Rule::exists('folders', 'id')->where('workspace_id', $workspace instanceof Workspace ? $workspace->id : null)->where('type', $type->value);
    }
}
