<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Services\Workflows\Builder\DraftEditor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** Change a step's config. */
final class UpdateNodeTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'update_node';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "Change an existing node's config, identified by its key. Fields in config_json are merged in and fields named in remove_fields are deleted: everything else on the node is kept. To turn off loop mode, remove \"_loop\".";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return $this->attemptEdit(function () use ($request): string {
            $key = $this->stringArgument($request, 'key');
            resolve(DraftEditor::class)->updateNode($this->session, $key, $this->objectArgument($request, 'config_json'), $this->stringListArgument($request, 'remove_fields'), $this->editor());

            return "Updated node [{$key}].";
        });
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'key' => $schema->string()->description('The key of the node to update.')->required(),
            'config_json' => $schema->string()->description('The config fields to set or replace, as a JSON object string.'),
            'remove_fields' => $schema->array()->items($schema->string())->description('Top-level config fields to delete from the node, e.g. ["_loop"].'),
        ];
    }
}
