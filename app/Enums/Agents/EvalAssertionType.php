<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** What a case expects of an answer: text it has or lacks, an exact answer, a tool it calls or not, or a rubric a judge model checks. */
enum EvalAssertionType: string
{
    case Contains = 'contains';
    case NotContains = 'not_contains';
    case Equals = 'equals';
    case ToolCalled = 'tool_called';
    case ToolNotCalled = 'tool_not_called';
    case Rubric = 'rubric';
}
