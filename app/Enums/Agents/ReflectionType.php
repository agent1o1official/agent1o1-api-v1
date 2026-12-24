<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** What a reflection proposes: a new skill, a fix to one, a change to the instructions, or a tool the agent lacked. */
enum ReflectionType: string
{
    case NewSkill = 'new_skill';
    case SkillFix = 'skill_fix';
    case InstructionUpdate = 'instruction_update';
    case ToolAccess = 'tool_access';
}
