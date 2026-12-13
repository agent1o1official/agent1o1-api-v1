<?php

declare(strict_types=1);

namespace App\Enums\Workflows;

/** Whether a workflow has ever been published. */
enum WorkflowStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
}
