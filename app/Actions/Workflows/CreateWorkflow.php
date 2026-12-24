<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Enums\Billing\PlanLimit;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\PlanLimits;
use Illuminate\Support\Str;

/** Create a workflow within the plan, with a slug from its name when none is given. */
final readonly class CreateWorkflow
{
    public function __construct(private PlanLimits $limits) {}

    /**
     * Create it.
     *
     * @param  array{name: string, slug?: ?string, description?: ?string, folder_id?: ?string}  $data
     *
     * @throws PlanLimitExceeded
     */
    public function handle(Workspace $workspace, array $data, ?User $creator = null): Workflow
    {
        $this->limits->assertCanCreate($workspace, PlanLimit::Workflows);

        $slug = $data['slug'] ?? '';

        return Workflow::query()->create([
            ...$data,
            'workspace_id' => $workspace->id,
            'slug' => $slug !== '' ? $slug : Str::slug($data['name']).'-'.Str::lower(Str::random(6)),
            'created_by' => $creator?->id,
        ]);
    }
}
