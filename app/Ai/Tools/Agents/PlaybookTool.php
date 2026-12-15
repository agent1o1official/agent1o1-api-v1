<?php

declare(strict_types=1);

namespace App\Ai\Tools\Agents;

use App\Actions\Workflows\StartWorkflowRun;
use App\Ai\Tools\Runtime\CheckPlaybookRunTool;
use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Runs\RunStatus;
use App\Exceptions\ApiException;
use App\Models\Runs\Run;
use App\Models\Runtime\Session;
use App\Models\Workflows\Workflow;
use App\Services\Ai\UntrustedContent;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** One published Playbook as an agent's tool; a Playbook can reach outside, so it counts as an outside action. */
final readonly class PlaybookTool implements ActsWithEffect, Tool
{
    private const int NAME_LENGTH = 64;

    private const int WAIT_SECONDS = 30;

    private const int OUTPUT_CHARS = 8000;

    public function __construct(
        private Workflow $workflow,
        private Session $session,
        private string $name,
    ) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Get the name each of an agent's Playbooks is called by, by its id; one whose name can't be written so, or is taken, is told apart by its id.
     *
     * @param  list<string>  $ids
     *
     * @return array<string, string>
     */
    public static function names(string $workspaceId, array $ids): array
    {
        $names = [];

        foreach (Workflow::query()->where('workspace_id', $workspaceId)->whereKey($ids)->orderBy('id')->pluck('name', 'id') as $id => $title) {
            $slug = Str::snake(Str::slug(is_string($title) ? $title : '', '_'));
            $name = Str::limit('playbook_'.$slug, self::NAME_LENGTH, '');
            $names[(string) $id] = $slug === '' || in_array($name, $names, true) ? Str::limit($name, self::NAME_LENGTH - 9, '').($slug === '' ? '' : '_').substr(str_replace('-', '', (string) $id), -8) : $name;
        }

        return $names;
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
            $run = $this->wait(resolve(StartWorkflowRun::class)->handle($this->workflow, $this->input($request->all()), $this->session->loadMissing('user')->user, 'agent'));
        } catch (ApiException $e) {
            return "Couldn't start it: {$e->getMessage()}";
        }

        if (! $run->status->isTerminal()) {
            return "Started \"{$this->workflow->name}\"; run id {$run->id}. It is {$run->status->value} and has no result yet. Look again with ".CheckPlaybookRunTool::NAME.' before you say how it went.';
        }

        return "Ran \"{$this->workflow->name}\"; run id {$run->id}. Status: {$run->status->value}".($run->error === null ? '' : ". Error: {$run->error}")
            .($run->output === null ? '' : "\n".UntrustedContent::wrap('playbook_output', Str::limit(json_encode($run->output, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '', self::OUTPUT_CHARS)));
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

    /** Give a quick run time to finish, so its result can be used in this reply. */
    private function wait(Run $run): Run
    {
        $deadline = now()->addSeconds(self::WAIT_SECONDS);

        while (in_array($run->status, [RunStatus::Pending, RunStatus::Running], true) && now()->lt($deadline)) {
            Sleep::for(500)->milliseconds();
            $run->refresh();
        }

        return $run;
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
