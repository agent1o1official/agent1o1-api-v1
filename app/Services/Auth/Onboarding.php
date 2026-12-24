<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Actions\Workspaces\InviteMember;
use App\Enums\Auth\DiscoverySource;
use App\Enums\Auth\JobRole;
use App\Enums\Auth\OnboardingStep;
use App\Enums\Workspaces\Permission;
use App\Enums\Workspaces\Role;
use App\Events\Auth\OnboardingMoved;
use App\Exceptions\Auth\OnboardingRefused;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * A new member's way from signing up to a working account: a workspace and a plan first, then the steps that help but can be put off.
 *
 * Signing up makes no workspace and no plan, so onboarding can't be finished
 * or dismissed until both exist. A skipped step stays open to come back to;
 * a step counts as done once the member moved past it, or once what it
 * collects already exists.
 */
final readonly class Onboarding
{
    public function __construct(private InviteMember $invite) {}

    /**
     * Get where the member stands.
     *
     * @return array<string, mixed>
     */
    public function state(User $user): array
    {
        $current = $this->current($user);
        $steps = array_map(fn (OnboardingStep $step): array => [
            'key' => $step->value,
            'label' => $step->label(),
            'description' => $step->description(),
            'skippable' => $step->isSkippable(),
            'completed' => $this->isCompleted($user, $step, $current),
            'skipped' => in_array($step, $this->skipped($user), true),
        ], OnboardingStep::cases());

        return [
            'current_step' => $current->value,
            'percent' => (int) round(count(array_filter(array_column($steps, 'completed'))) / count($steps) * 100),
            'completed' => $user->getAttribute('onboarding_completed_at') !== null,
            'dismissed' => $user->getAttribute('onboarding_dismissed_at') !== null,
            'discovery_answered' => $user->getAttribute('discovery_source') !== null,
            'job_role' => $user->getAttribute('job_role'),
            'steps' => $steps,
        ];
    }

    /**
     * Save the member's role and move on.
     *
     * @return array<string, mixed>
     */
    public function chooseRole(User $user, JobRole $role): array
    {
        $user->forceFill(['job_role' => $role->value])->save();
        $this->advancePast($user, OnboardingStep::RoleSelection);

        return $this->state($user);
    }

    /**
     * Confirm the free plan, or one the workspace already holds, and move on; a paid plan is bought at checkout.
     *
     * @return array<string, mixed>
     *
     * @throws OnboardingRefused
     */
    public function choosePlan(User $user, string $planSlug): array
    {
        $plan = Plan::query()->where('slug', $planSlug)->where('is_active', true)->first() ?? throw new OnboardingRefused('That plan is not available.');

        if ($plan->price_monthly > 0 && ! $this->hasPlan($user)) {
            throw new OnboardingRefused('Buy a paid plan at checkout; onboarding moves on once it is active.');
        }

        $this->advancePast($user, OnboardingStep::ChoosePlan, planConfirmed: true);

        return $this->state($user);
    }

    /**
     * Invite teammates to the member's workspace and move on.
     *
     * @param  list<string>  $emails
     *
     * @return array<string, mixed>
     *
     * @throws OnboardingRefused
     * @throws AuthorizationException when the member may not invite people to the workspace
     */
    public function inviteTeam(User $user, array $emails, Role $role, ?string $note = null): array
    {
        $workspace = $this->workspace($user) ?? throw new OnboardingRefused('Create a workspace before inviting your team.');

        if ($workspace->isSuspended() || ! $workspace->allows($user, Permission::MemberInvite)) {
            throw new AuthorizationException('You are not allowed to invite people to this workspace.');
        }

        foreach ($emails as $email) {
            $this->invite->handle($workspace, $email, $role, $user, $note);
        }

        $this->advancePast($user, OnboardingStep::InviteTeam);

        return $this->state($user);
    }

    /**
     * Save how the member found us; it moves no step.
     *
     * @return array<string, mixed>
     */
    public function answerDiscovery(User $user, DiscoverySource $source): array
    {
        $user->forceFill(['discovery_source' => $source->value])->save();

        return $this->state($user);
    }

    /**
     * Move past a finished step, so signing in again resumes after it.
     *
     * @return array<string, mixed>
     *
     * @throws OnboardingRefused
     */
    public function continue(User $user, OnboardingStep $step): array
    {
        if ($step === OnboardingStep::CreateWorkspace && ! $this->workspace($user) instanceof Workspace) {
            throw new OnboardingRefused('Create a workspace before continuing.');
        }

        if ($step === OnboardingStep::ChoosePlan && ! $this->isCompleted($user, $step, $this->current($user))) {
            throw new OnboardingRefused('Choose a plan before continuing.');
        }

        $this->advancePast($user, $step);

        return $this->state($user);
    }

    /**
     * Put a step off: the member moves on, and the step stays open.
     *
     * @return array<string, mixed>
     *
     * @throws OnboardingRefused
     */
    public function skip(User $user, OnboardingStep $step): array
    {
        if (! $step->isSkippable()) {
            throw new OnboardingRefused('This step can\'t be skipped.');
        }

        $user->forceFill(['onboarding_skipped_steps' => array_values(array_unique([...array_map(fn (OnboardingStep $skipped): string => $skipped->value, $this->skipped($user)), $step->value]))])->save();
        $this->moveTo($user, $step->next() ?? $step);
        event(new OnboardingMoved($user, OnboardingMoved::STEP_SKIPPED, $step));

        return $this->state($user);
    }

    /**
     * Finish onboarding.
     *
     * @return array<string, mixed>
     *
     * @throws OnboardingRefused
     */
    public function complete(User $user): array
    {
        $this->requireAccountSetup($user);

        if ($user->getAttribute('onboarding_completed_at') === null) {
            $user->forceFill(['onboarding_completed_at' => now()])->save();
            event(new OnboardingMoved($user, OnboardingMoved::COMPLETED));
        }

        return $this->state($user);
    }

    /**
     * Hide onboarding without finishing it.
     *
     * @throws OnboardingRefused
     */
    public function dismiss(User $user): void
    {
        $this->requireAccountSetup($user);

        if ($user->getAttribute('onboarding_dismissed_at') === null) {
            $user->forceFill(['onboarding_dismissed_at' => now()])->save();
            event(new OnboardingMoved($user, OnboardingMoved::DISMISSED));
        }
    }

    /**
     * Get how many of the steps before a first automation are still open, at least one.
     */
    public function stepsToFirstAutomation(User $user): int
    {
        $current = $this->current($user);

        return max(1, count(array_filter([OnboardingStep::CreateWorkspace, OnboardingStep::ChooseTemplate, OnboardingStep::ChoosePlan], fn (OnboardingStep $step): bool => ! $this->isCompleted($user, $step, $current))));
    }

    /**
     * Stop unless the member has a workspace and a plan.
     *
     * @throws OnboardingRefused
     */
    private function requireAccountSetup(User $user): void
    {
        if (! $this->workspace($user) instanceof Workspace) {
            throw new OnboardingRefused('Create a workspace to finish onboarding.');
        }

        if (! $this->isCompleted($user, OnboardingStep::ChoosePlan, $this->current($user))) {
            throw new OnboardingRefused('Choose a plan to finish onboarding.');
        }
    }

    /** Determine whether a step is done. */
    private function isCompleted(User $user, OnboardingStep $step, OnboardingStep $current): bool
    {
        if ($user->getAttribute('onboarding_completed_at') !== null) {
            return true;
        }

        if (in_array($step, $this->skipped($user), true)) {
            return false;
        }

        return match ($step) {
            OnboardingStep::CreateWorkspace => $this->workspace($user) instanceof Workspace,
            OnboardingStep::RoleSelection => $user->getAttribute('job_role') !== null,
            OnboardingStep::ChoosePlan => $step->ordinal() < $current->ordinal() || $this->hasPlan($user),
            default => $step->ordinal() < $current->ordinal(),
        };
    }

    /** Determine whether the member's workspace has a plan to run on; a member of someone else's workspace has nothing to choose. */
    private function hasPlan(User $user): bool
    {
        $workspace = $this->workspace($user);

        return $workspace instanceof Workspace && ($workspace->owner_id !== $user->id || $workspace->activeSubscription() instanceof Subscription || $workspace->activePlanGrant() instanceof PlanGrant);
    }

    /** Move past a step, out of the skipped list, never backwards. */
    private function advancePast(User $user, OnboardingStep $step, bool $planConfirmed = false): void
    {
        $user->forceFill(['onboarding_skipped_steps' => array_values(array_filter(array_map(fn (OnboardingStep $skipped): string => $skipped->value, $this->skipped($user)), fn (string $value): bool => $value !== $step->value))])->save();
        $this->moveTo($user, $step->next() ?? $step, $planConfirmed);
        event(new OnboardingMoved($user, OnboardingMoved::STEP_COMPLETED, $step));
    }

    /** Make a step current unless the member is already further on; nothing carries them past an unchosen plan except choosing one. */
    private function moveTo(User $user, OnboardingStep $target, bool $planConfirmed = false): void
    {
        $current = $this->current($user);

        if (! $planConfirmed && $current->ordinal() <= OnboardingStep::ChoosePlan->ordinal() && $target->ordinal() > OnboardingStep::ChoosePlan->ordinal() && ! $this->hasPlan($user)) {
            $target = $current;
        }

        if ($target->ordinal() > $current->ordinal()) {
            $user->forceFill(['onboarding_current_step' => $target->value])->save();
        }
    }

    /** Get the member's current step. */
    private function current(User $user): OnboardingStep
    {
        $value = $user->getAttribute('onboarding_current_step');

        return is_string($value) ? OnboardingStep::tryFrom($value) ?? OnboardingStep::first() : OnboardingStep::first();
    }

    /**
     * Get the steps the member put off.
     *
     * @return list<OnboardingStep>
     */
    private function skipped(User $user): array
    {
        $values = $user->getAttribute('onboarding_skipped_steps');

        return is_array($values) ? array_values(array_filter(array_map(fn (mixed $value): ?OnboardingStep => is_string($value) ? OnboardingStep::tryFrom($value) : null, $values))) : [];
    }

    /** Get the member's current workspace. */
    private function workspace(User $user): ?Workspace
    {
        return $user->current_workspace_id === null ? null : Workspace::query()->find($user->current_workspace_id);
    }
}
