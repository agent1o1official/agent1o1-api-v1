<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Actions\Workflows\StartWorkflowRun;
use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Exceptions\ApiException;
use App\Models\Runtime\Session;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** One published Playbook as an agent's tool; a Playbook can reach outside, so it counts as an outside action. */
final readonly class PlaybookTool implements ActsWithEffect, Tool
{
    private const int NAME_LENGTH = 64;

    public function __construct(
        private Workflow $workflow,
        private Session $session,
    ) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::nameFor($this->workflow->name);
    }

    /** Get the tool name a Playbook of this name is called by. */
    public static function nameFor(string $workflowName): string
    {
        return Str::limit('playbook_'.Str::snake(Str::slug($workflowName, '_')), self::NAME_LENGTH, '');
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "Runs the Playbook \"{$this->workflow->name}\"".($this->workflow->description === null ? '' : ": {$this->workflow->description}").($this->workflow->input_schema === null ? '' : '. Input: '.json_encode($this->workflow->input_schema, JSON_UNESCAPED_SLASHES));
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        try {
            $run = resolve(StartWorkflowRun::class)->handle($this->workflow, $this->input($request->all()), $this->session->loadMissing('user')->user, 'agent');
        } catch (ApiException $e) {
            return "Couldn't start it: {$e->getMessage()}";
        }

        return "Started \"{$this->workflow->name}\"; run id {$run->id}.";
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['input_json' => $schema->string()->description('The Playbook\'s input as a JSON object.')];
    }

    /**
     * Running a Playbook reaches outside.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::External;
    }

    /**
     * Name the Playbook and its input.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        $input = $this->input($arguments);

        return new ActionPreview(
            title: "Run the Playbook \"{$this->workflow->name}\"",
            summary: $this->workflow->description,
            contentPreview: $input === [] ? null : (json_encode($input, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: null),
        );
    }

    /**
     * Read the input given.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @return array<string, mixed>
     */
    private function input(array $arguments): array
    {
        $decoded = json_decode(Cast::string($arguments['input_json'] ?? ''), true);

        return is_array($decoded) ? Cast::array($decoded) : [];
    }
}
