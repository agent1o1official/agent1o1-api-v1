<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** A count a plan can cap, looked up in the plan's limits by its value. */
enum PlanLimit: string
{
    case Workflows = 'workflows';
    case Agents = 'agents';
    case Members = 'members';
    case Pages = 'pages';
    case ActiveTriggers = 'active_triggers';

    /** Get the label people see. */
    public function label(): string
    {
        return str_replace('_', ' ', $this->value);
    }
}
