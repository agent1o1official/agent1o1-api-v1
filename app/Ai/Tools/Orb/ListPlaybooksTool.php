<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Models\Runtime\Session;
use App\Models\Workflows\Workflow;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** List the workspace's published Playbooks Orb can run. */
final readonly class ListPlaybooksTool implements Tool
{
    public const string NAME = 'list_playbooks';

    private const int LIMIT = 50;

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Lists the workspace\'s published Playbooks (automations) with their ids, descriptions and the input each expects, optionally matching a search.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $search = $request->string('search')->trim()->toString();

        $lines = Workflow::query()
            ->where('workspace_id', $this->session->workspace_id)
            ->visible()
            ->whereNotNull('current_version_id')
            ->when($search !== '', fn (Builder $query): Builder => $query->whereLike('name', '%'.addcslashes($search, '\\%_').'%'))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Workflow $workflow): string => "[{$workflow->id}] {$workflow->name}".($workflow->description === null ? '' : ": {$workflow->description}").($workflow->input_schema === null ? '' : ' · input: '.json_encode($workflow->input_schema, JSON_UNESCAPED_SLASHES)));

        return $lines->isEmpty() ? 'No published Playbooks match.' : $lines->implode("\n");
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['search' => $schema->string()];
    }
}
