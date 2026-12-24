<?php

declare(strict_types=1);

namespace App\Enums\Agents;

use App\Enums\Integrations\ActionEffect;

/** How freely an agent acts, strictest first: read only, ask before any change, carry out an approved plan, let a reviewer pass what is safe, or act alone except for what can't be undone. */
enum AgentAutonomy: string
{
    case ReadOnly = 'read_only';
    case Ask = 'ask';
    case Plan = 'plan';
    case Smart = 'smart';
    case Autopilot = 'autopilot';

    /** Get the least effect that waits for a person; read-only agents never get that far. */
    public function threshold(): ActionEffect
    {
        return match ($this) {
            self::ReadOnly, self::Ask, self::Plan, self::Smart => ActionEffect::Write,
            self::Autopilot => ActionEffect::Destructive,
        };
    }

    /** Get its place from strictest to freest. */
    public function rank(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    /** Get what the agent is told about acting, so it plans around approvals instead of being surprised by them. */
    public function note(): string
    {
        return match ($this) {
            self::ReadOnly => 'You are read-only: you can look things up but never change anything. Offer to explain what you would do instead.',
            self::Ask => 'Anything you do that changes something waits for a person to approve it first.',
            self::Plan => 'Before changing anything, propose a plan with submit_plan and wait for it to be approved. Then carry out exactly its steps.',
            self::Smart => 'Low-risk actions run straight away; riskier ones wait for a person to approve them.',
            self::Autopilot => "Most actions run without asking, but ones that can't be undone wait for a person to approve them.",
        };
    }
}
