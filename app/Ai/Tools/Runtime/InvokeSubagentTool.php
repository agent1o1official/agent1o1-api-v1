<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Data\Runtime\SubagentTarget;
use App\Models\Runtime\Session;
use App\Services\Runtime\SubAgents\SubagentTasks;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Start a sub-agent on a self-contained task in the background. */
final readonly class InvokeSubagentTool implements Tool
{
    public const string NAME = 'invoke_subagent';

    /**
     * @param  list<SubagentTarget>  $targets
     */
    public function __construct(
        private Session $session,
        private array $targets,
    ) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        $lines = implode("\n", array_map(fn (SubagentTarget $target): string => "- {$target->name}: {$target->description}", $this->targets));

        return 'Starts a subagent on a task in the background and returns immediately, so several can work in parallel. Give each a DIFFERENT, complete, self-contained part of the work: it starts fresh, cannot see this conversation and cannot talk to the person. Start every subtask first, then call '.WaitForSubagentsTool::NAME.' once to collect the results, and combine them yourself. Do a single task yourself instead of delegating it.'
            ."\nAvailable subagents:\n{$lines}";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $name = trim($request->string('agent')->toString());
        $task = trim($request->string('task')->toString());
        $target = array_find($this->targets, fn (SubagentTarget $target): bool => strcasecmp($target->name, $name) === 0);

        if (! $target instanceof SubagentTarget) {
            return "No subagent named \"{$name}\". Available: ".implode(', ', array_map(fn (SubagentTarget $target): string => $target->name, $this->targets)).'.';
        }

        if ($task === '') {
            return 'Give the subagent a task.';
        }

        $started = resolve(SubagentTasks::class)->start($this->session, $target, $task);

        return is_string($started) ? $started : json_encode(['task_id' => $started->id, 'agent' => $target->name, 'status' => 'started'], JSON_THROW_ON_ERROR);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'agent' => $schema->string()->enum(array_map(fn (SubagentTarget $target): string => $target->name, $this->targets))->description('Which subagent to start.')->required(),
            'task' => $schema->string()->description('The complete task, with any context the subagent needs.')->required(),
        ];
    }
}
