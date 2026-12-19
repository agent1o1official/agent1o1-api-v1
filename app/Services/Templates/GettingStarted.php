<?php

declare(strict_types=1);

namespace App\Services\Templates;

use App\Enums\Auth\JobRole;
use App\Enums\Runs\RunStatus;
use App\Enums\Templates\GettingStartedStep;
use App\Enums\Templates\TemplateType;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Runs\Run;
use App\Models\Templates\Template;
use App\Models\Triggers\Trigger;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Diagnostics\NodeTester;

/**
 * A new workspace's checklist, read off what it has done, so it can't be ticked by clicking through a screen.
 *
 * A teammate's first run counts for everyone; hiding the checklist is each
 * member's own choice. Until there is a Playbook, it suggests templates for
 * the member's kind of work.
 */
final readonly class GettingStarted
{
    private const int SUGGESTED = 3;

    /**
     * Get the checklist for a member.
     *
     * @return array{dismissed: bool, completed: bool, steps: list<array{key: string, label: string, description: string, completed: bool}>, templates: list<array<string, mixed>>}
     */
    public function for(Workspace $workspace, User $user): array
    {
        $steps = array_map(fn (GettingStartedStep $step): array => ['key' => $step->value, 'label' => $step->label(), 'description' => $step->description(), 'completed' => $this->isDone($workspace, $step)], GettingStartedStep::cases());

        return [
            'dismissed' => $workspace->members()->where('user_id', $user->id)->whereNotNull('getting_started_dismissed_at')->exists(),
            'completed' => array_all($steps, fn (array $step): bool => $step['completed']),
            'steps' => $steps,
            'templates' => $this->suggestions($workspace, $user),
        ];
    }

    /** Hide it for a member. */
    public function dismiss(Workspace $workspace, User $user): void
    {
        $workspace->members()->where('user_id', $user->id)->whereNull('getting_started_dismissed_at')->update(['getting_started_dismissed_at' => now()]);
    }

    /** Determine whether the workspace did it; only a run that worked counts, and not a step test. */
    private function isDone(Workspace $workspace, GettingStartedStep $step): bool
    {
        return match ($step) {
            GettingStartedStep::RunPlaybook => Run::query()->where('workspace_id', $workspace->id)->whereNotNull('workflow_id')->where('status', RunStatus::Completed)->where('trigger_type', '!=', NodeTester::TRIGGER_TYPE)->exists(),
            GettingStartedStep::ConnectApp => ConnectorCredential::query()->where('workspace_id', $workspace->id)->exists(),
            GettingStartedStep::ActivateTrigger => Trigger::query()->where('workspace_id', $workspace->id)->where('is_active', true)->exists(),
            GettingStartedStep::CreateAgent => Agent::query()->where('workspace_id', $workspace->id)->exists(),
            GettingStartedStep::InviteTeammate => $workspace->invitations()->exists() || $workspace->members()->count() > 1,
        };
    }

    /**
     * Suggest Playbook templates, those for the member's role first; none once the workspace has a Playbook of its own.
     *
     * @return list<array<string, mixed>>
     */
    private function suggestions(Workspace $workspace, User $user): array
    {
        if (Workflow::query()->where('workspace_id', $workspace->id)->where('is_internal', false)->exists()) {
            return [];
        }

        $role = $user->getAttribute('job_role');
        $categories = $this->categoriesFor(is_string($role) ? JobRole::tryFrom($role) : null);

        return array_values(Template::query()->visibleTo($workspace)->where('type', TemplateType::Workflow)->orderByDesc('is_featured')->orderBy('sort_order')->get(['id', 'name', 'description', 'category', 'icon', 'color'])
            ->sortBy(fn (Template $template): int => in_array($template->category, $categories, true) ? 0 : 1)
            ->take(self::SUGGESTED)
            ->map(fn (Template $template): array => $template->only(['id', 'name', 'description', 'category', 'icon', 'color']))->all());
    }

    /**
     * Get the template categories for a kind of work.
     *
     * @return list<string>
     */
    private function categoriesFor(?JobRole $role): array
    {
        return match ($role) {
            JobRole::Sales => ['Sales & Outreach'],
            JobRole::Marketing => ['Marketing & Content'],
            JobRole::Operations, JobRole::Product => ['Productivity & Ops', 'Data & Analytics'],
            JobRole::Support => ['Support & Success'],
            JobRole::Engineering, JobRole::Security => ['Engineering & IT'],
            JobRole::Hr => ['HR & Recruiting'],
            JobRole::Legal => ['Legal & Compliance'],
            JobRole::Finance => ['Finance & Accounting'],
            JobRole::Founder, JobRole::Other, null => [],
        };
    }
}
