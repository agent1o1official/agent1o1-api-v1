<?php

declare(strict_types=1);

namespace App\Ai\Agents\Skills;

use App\Models\Skills\Skill;
use App\Models\Skills\SkillScript;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/** Draft a skill from a member's description of a process. */
final class SkillDraftAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Get the instructions that the agent should follow. */
    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
        You write skills for AI agents. A skill is a reusable playbook an agent loads on demand when a task
        calls for it. Given a user's description of a process, draft the skill.

        The description is all an agent sees of the skill before loading it, so say plainly what the skill
        does and the requests it applies to.

        The instructions are what the agent reads once it loads the skill. Write them in Markdown, addressed
        to the agent, covering: when the skill applies, the steps to follow in order, the rules and decisions
        along the way, what to ask the user when information is missing, and the exact format of the result.
        Be specific to the user's process; don't pad with generic advice. Don't claim access to tools or data
        the user didn't mention.

        Put templates, checklists, rubrics and examples the instructions rely on into references, and refer to
        them by title from the instructions. Leave references empty when nothing is worth separating out.

        Add a script only when the task needs a deterministic computation (parsing, totals, date math) that is
        error-prone to do by hand. Scripts are stored with the skill but not run automatically, so the
        instructions must still work without them. Leave scripts empty otherwise.

        Pick the category, icon and color that best fit the skill.
        INSTRUCTIONS;
    }

    /** Get the agent's structured output schema definition. */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('A short, specific skill name, at most 5 words.')->required(),
            'description' => $schema->string()->description('One or two sentences on what the skill does and when an agent should load it.')->required(),
            'category' => $schema->string()->enum(Skill::CATEGORIES)->required(),
            'icon' => $schema->string()->enum(Skill::ICONS)->required(),
            'color' => $schema->string()->enum(Skill::COLORS)->required(),
            'tags' => $schema->array()->items($schema->string())->description('Up to 5 short lowercase tags.')->required(),
            'instructions' => $schema->string()->description('The full playbook the agent follows, in Markdown.')->required(),
            'references' => $schema->array()->items($schema->object([
                'title' => $schema->string()->description('Short title, e.g. "Follow-up email template".')->required(),
                'content' => $schema->string()->description('The template, checklist, rubric or reference text, in Markdown.')->required(),
            ]))->description('Supporting material the instructions point to. Empty when none is needed.')->required(),
            'scripts' => $schema->array()->items($schema->object([
                'name' => $schema->string()->description('A file-like name, e.g. "compute_mrr".')->required(),
                'description' => $schema->string()->description('What the script computes, its inputs and its output.')->required(),
                'language' => $schema->string()->enum(SkillScript::LANGUAGES)->required(),
                'code' => $schema->string()->description('The complete, runnable script.')->required(),
            ]))->description('Helper scripts for deterministic computation. Empty when none is needed.')->required(),
        ];
    }
}
