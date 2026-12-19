<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Models\Runs\Run;
use App\Models\Runtime\Session;
use App\Services\Ai\UntrustedContent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** See how a Playbook run is going, and its output once done. */
final readonly class CheckPlaybookRunTool implements Tool
{
    public const string NAME = 'check_playbook_run';

    private const int OUTPUT_CHARS = 4000;

    /** @param  ?list<string>  $playbookIds  null for any of the workspace's Playbooks */
    public function __construct(private Session $session, private ?array $playbookIds = null) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Gets the status of a Playbook run by its run id, with its output or error once it finishes.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $run = Run::query()->where('workspace_id', $this->session->workspace_id)->workflowRuns()
            ->when($this->playbookIds !== null, fn (Builder $query): Builder => $query->whereIn('runnable_id', $this->playbookIds ?? []))->find($request->string('run_id')->toString());

        if (! $run instanceof Run) {
            return 'No such run.';
        }

        $output = $run->output === null ? '' : "\n".UntrustedContent::wrap('playbook_output', Str::limit(json_encode($run->output, JSON_UNESCAPED_SLASHES) ?: '', self::OUTPUT_CHARS));

        return "Status: {$run->status->value}".($run->error === null ? '' : ". Error: {$run->error}").$output;
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['run_id' => $schema->string()->required()];
    }
}
