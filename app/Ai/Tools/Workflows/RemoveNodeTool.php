<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Services\Workflows\Builder\DraftEditor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** Remove a step and its connections. */
final class RemoveNodeTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'remove_node';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Remove a node from the draft by its key, together with every edge into or out of it.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return $this->attemptEdit(function () use ($request): string {
            $key = $this->stringArgument($request, 'key');
            resolve(DraftEditor::class)->removeNode($this->session, $key, $this->editor());

            return "Removed node [{$key}].";
        });
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['key' => $schema->string()->description('The key of the node to remove.')->required()];
    }
}
