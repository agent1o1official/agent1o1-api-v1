<?php

declare(strict_types=1);

namespace App\Enums\Templates;

/** The home page's checklist for a new workspace, in order; each is something it has really done, never a form. */
enum GettingStartedStep: string
{
    case RunPlaybook = 'run_playbook';
    case ConnectApp = 'connect_app';
    case ActivateTrigger = 'activate_trigger';
    case CreateAgent = 'create_agent';
    case InviteTeammate = 'invite_teammate';

    /** Get the label people see. */
    public function label(): string
    {
        return match ($this) {
            self::RunPlaybook => 'Run your first Playbook',
            self::ConnectApp => 'Connect an app',
            self::ActivateTrigger => 'Put a Playbook on autopilot',
            self::CreateAgent => 'Create an agent',
            self::InviteTeammate => 'Invite a teammate',
        };
    }

    /** Get the line under it. */
    public function description(): string
    {
        return match ($this) {
            self::RunPlaybook => 'Start from a template and watch it finish.',
            self::ConnectApp => 'Link the tools your Playbooks will work in.',
            self::ActivateTrigger => 'Turn on a trigger so it runs by itself.',
            self::CreateAgent => 'Give an AI agent a job and the tools to do it.',
            self::InviteTeammate => 'Build and review automations together.',
        };
    }
}
