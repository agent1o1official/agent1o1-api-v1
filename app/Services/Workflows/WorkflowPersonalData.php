<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Contracts\Auth\PersonalDataSource;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;

/** The Playbooks a person made. */
final class WorkflowPersonalData implements PersonalDataSource
{
    /** Get it. */
    public function personalData(User $user): array
    {
        return [
            'content/playbooks' => Workflow::query()->where('created_by', $user->id)->get()->map(fn (Workflow $workflow): array => $workflow->only(['id', 'workspace_id', 'name', 'description', 'created_at', 'updated_at']))->all(),
        ];
    }
}
