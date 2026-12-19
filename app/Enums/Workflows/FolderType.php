<?php

declare(strict_types=1);

namespace App\Enums\Workflows;

/** What a folder holds. */
enum FolderType: string
{
    case Workflow = 'workflow';
    case Agent = 'agent';
}
