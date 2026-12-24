<?php

declare(strict_types=1);

namespace App\Enums\Auth;

/** A step of a new member's onboarding, in order; the workspace and the plan set the account up and can't be put off. */
enum OnboardingStep: string
{
    case CreateWorkspace = 'create_workspace';
    case RoleSelection = 'role_selection';
    case ChooseTemplate = 'choose_template';
    case ChoosePlan = 'choose_plan';
    case ConnectAi = 'connect_ai';
    case ConnectApps = 'connect_apps';
    case InviteTeam = 'invite_team';

    /** Get where someone who hasn't started is. */
    public static function first(): self
    {
        return self::CreateWorkspace;
    }

    /** Get the label people see. */
    public function label(): string
    {
        return match ($this) {
            self::CreateWorkspace => 'Create workspace',
            self::RoleSelection => 'Your role',
            self::ChooseTemplate => 'Choose a template',
            self::ChoosePlan => 'Choose a plan',
            self::ConnectAi => 'Connect AI',
            self::ConnectApps => 'Connect apps',
            self::InviteTeam => 'Invite your team',
        };
    }

    /** Get what the step is for. */
    public function description(): string
    {
        return match ($this) {
            self::CreateWorkspace => 'Create a workspace to organise your work.',
            self::RoleSelection => 'Tell us your role so we can tailor what you see.',
            self::ChooseTemplate => 'Start from a ready-made workflow, agent or page.',
            self::ChoosePlan => 'Choose the plan that fits your team.',
            self::ConnectAi => 'Connect your own AI provider, or start on the included models.',
            self::ConnectApps => 'Connect the apps you use every day.',
            self::InviteTeam => 'Invite teammates to work with you.',
        };
    }

    /** Determine whether the step may be put off. */
    public function isSkippable(): bool
    {
        return ! in_array($this, [self::CreateWorkspace, self::ChoosePlan], true);
    }

    /** Get the step after this one, or null for the last. */
    public function next(): ?self
    {
        $cases = self::cases();
        $index = array_search($this, $cases, true);

        return is_int($index) ? $cases[$index + 1] ?? null : null;
    }

    /** Get the step's place in the order. */
    public function ordinal(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
