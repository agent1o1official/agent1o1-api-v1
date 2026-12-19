<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Enums\Billing\PlanLimit;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Workflows\Workflow;
use App\Services\Billing\PlanLimits;
use App\Services\Pages\PageSchema;

/** Make a page for a Playbook, from a starter layout or from content given (such as a template's). */
final readonly class CreatePage
{
    /** Create a new action instance. */
    public function __construct(private PageSchema $schema, private PlanLimits $limits) {}

    /**
     * Make it.
     *
     * @param  ?array<string, mixed>  $content
     */
    public function handle(Workflow $workflow, User $creator, ?string $name = null, ?string $description = null, ?array $content = null): Page
    {
        $this->limits->assertCanCreate($workflow->workspace, PlanLimit::Pages);
        $name = filled($name) ? $name : $workflow->name;

        return Page::query()->create([
            'workspace_id' => $workflow->workspace_id,
            'workflow_id' => $workflow->id,
            'created_by' => $creator->id,
            'name' => $name,
            'description' => $description,
            'content' => $content === null ? $this->schema->starter($workflow, $name) : $this->schema->fromTemplate($content, $workflow, $name),
        ]);
    }
}
