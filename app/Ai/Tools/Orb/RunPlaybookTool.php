<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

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

/** Start one of the workspace's published Playbooks as the member; a Playbook can do anything, so it always asks first. */
final readonly class RunPlaybookTool implements ActsWithEffect, Tool
{
    public const string NAME = 'run_playbook';

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Starts a published Playbook by its id from list_playbooks, with its input as a JSON object. It runs in the background; check on it with check_playbook_run.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $workflow = $this->workflow($request->string('playbook_id')->toString());

        if (! $workflow instanceof Workflow) {
            return 'No such Playbook. Use list_playbooks to find its id.';
        }

        try {
            $run = resolve(StartWorkflowRun::class)->handle($workflow, $this->input($request->all()), $this->session->loadMissing('user')->user, 'orb');
        } catch (ApiException $e) {
            return "Couldn't start it: {$e->getMessage()}";
        }

        return "Started \"{$workflow->name}\"; run id {$run->id}.";
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'playbook_id' => $schema->string()->required(),
            'input_json' => $schema->string()->description('The Playbook\'s input as a JSON object, e.g. {"email": "sam@acme.com"}.'),
        ];
    }

    /**
     * Running a Playbook reaches outside, so it waits for a decision.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::External;
    }

    /**
     * Name the Playbook and its input for the member.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        $workflow = $this->workflow(Cast::string($arguments['playbook_id'] ?? ''));
        $input = $this->input($arguments);

        return new ActionPreview(
            title: 'Run the Playbook "'.($workflow->name ?? 'unknown').'"',
            summary: $workflow?->description,
            // Names the Playbook, so a rule saved from this card covers only this one.
            destination: $workflow instanceof Workflow ? "{$workflow->name} ({$workflow->id})" : null,
            contentPreview: $input === [] ? null : (json_encode($input, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: null),
        );
    }

    /** Find a published Playbook in the member's workspace. */
    private function workflow(string $id): ?Workflow
    {
        return Str::isUuid($id) ? Workflow::query()->where('workspace_id', $this->session->workspace_id)->visible()->whereNotNull('current_version_id')->find($id) : null;
    }

    /**
     * Read the input the model gave.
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
