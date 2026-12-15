<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Models\Agents\AgentConversation;
use App\Services\Agents\Safety\AgentPlans;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Lay out the actions an agent in plan mode means to take; once a person approves the plan, its steps run without asking again. */
final readonly class SubmitPlanTool implements ActsWithEffect, Tool
{
    public const string NAME = 'submit_plan';

    public function __construct(private AgentConversation $conversation) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Proposes a plan for the person to approve before you change anything. List every action you will take, in order: the exact tool name, a short summary, and in arguments_json only the arguments that matter to them, such as who it goes to. Look up what you need first. A new plan replaces the one before.';
    }

    /** Keep the approved plan. */
    public function handle(Request $request): string
    {
        $steps = $this->steps($request->all());

        if ($steps === []) {
            return 'The plan had no steps, so there is nothing to carry out.';
        }

        resolve(AgentPlans::class)->approve($this->conversation, $request->string('goal')->toString(), $steps);

        return 'The plan is approved. Carry out its steps now, with the same tools and arguments; each runs once without asking. Anything else asks again.';
    }

    /**
     * A plan always waits for a person.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::Write;
    }

    /**
     * Show the goal and each step.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        $lines = array_map(fn (array $step, int $index): string => ($index + 1).". {$step['summary']}".($step['arguments'] === [] ? '' : ' '.json_encode($step['arguments'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), $this->steps($arguments), array_keys($this->steps($arguments)));

        return new ActionPreview(title: 'Approve this plan', summary: Cast::string($arguments['goal'] ?? '') ?: null, contentPreview: implode("\n", $lines) ?: null);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'goal' => $schema->string()->required()->description('What the plan achieves, in one sentence.'),
            'steps' => $schema->array()->items($schema->object([
                'tool' => $schema->string()->required(),
                'summary' => $schema->string()->required(),
                'arguments_json' => $schema->string()->description('The arguments you commit to, as a JSON object.'),
            ]))->required(),
        ];
    }

    /**
     * Read the steps given.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return list<array{tool: string, summary: string, arguments: array<string, mixed>, done: bool}>
     */
    private function steps(array $arguments): array
    {
        $steps = [];

        foreach (array_slice(Cast::rows($arguments['steps'] ?? []), 0, 50) as $step) {
            $tool = Cast::string($step['tool'] ?? '');
            $committed = json_decode(Cast::string($step['arguments_json'] ?? ''), true);

            if ($tool !== '') {
                $steps[] = ['tool' => $tool, 'summary' => Cast::string($step['summary'] ?? '') ?: $tool, 'arguments' => is_array($committed) ? Cast::array($committed) : [], 'done' => false];
            }
        }

        return $steps;
    }
}
