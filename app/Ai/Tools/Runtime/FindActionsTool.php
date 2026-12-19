<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Services\Runtime\Tools\ToolShelf;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Find the actions of the connected apps that fit what is needed; they can be called from the next step on. */
final readonly class FindActionsTool implements Tool
{
    public const string NAME = 'find_actions';

    public function __construct(private ToolShelf $shelf) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Finds actions in the connected apps and adds them to your tools. There are more than fit on your list, so use this first whenever you need an app action you don\'t see. Say the app and what to do, such as "gmail search messages" or "slack post message"; then call the ones it found.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $found = $this->shelf->find($request->string('query')->toString());

        return $found === []
            ? 'Nothing matches. Try the app\'s name with a simpler word, such as "calendar list" or "hubspot contact".'
            : "You can now call these:\n".implode("\n", array_map(fn (string $name, string $does): string => "- {$name}: {$does}", array_keys($found), $found));
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['query' => $schema->string()->required()];
    }
}
