<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** What an agent's tool is: an app step, a Playbook, a knowledge collection, a skill, or another agent it hands tasks to. */
enum AgentToolKind: string
{
    case Node = 'node';
    case Playbook = 'playbook';
    case Knowledge = 'knowledge';
    case Skill = 'skill';
    case Subagent = 'subagent';
}
