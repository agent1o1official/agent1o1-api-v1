<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use Illuminate\Support\Facades\DB;

/** Delete a trashed workflow for good, with its triggers and the hidden children the engine made for its looped steps. */
final readonly class ForceDeleteWorkflow
{
    /** Delete it and its children. */
    public function handle(Workflow $workflow): void
    {
        DB::transaction(function () use ($workflow): void {
            Workflow::query()->withTrashed()->where('workspace_id', $workflow->workspace_id)->where('is_internal', true)->where('slug', 'like', "loop-{$workflow->id}-%")->get()->each->forceDelete();
            Trigger::query()->where('target_type', 'workflow')->where('target_id', $workflow->id)->get()->each->delete();
            $workflow->forceDelete();
        });
    }
}
