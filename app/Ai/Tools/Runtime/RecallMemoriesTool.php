<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Models\Runtime\Memory;
use App\Models\Runtime\Session;
use App\Services\Runtime\Memory\MemoryStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Search remembered facts beyond the ones in the instructions. */
final readonly class RecallMemoriesTool implements Tool
{
    public const string NAME = 'recall_memories';

    public function __construct(
        private Session $session,
        private string $scope,
    ) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Searches the facts you remembered that are not listed in your instructions. Use it when an older fact about the person or their work might matter. Pass a word or two to look for, e.g. "billing" or "manager".';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $matches = resolve(MemoryStore::class)->search($this->session, $this->scope, $request->string('query')->toString());

        return $matches->isEmpty() ? 'No remembered facts match that.' : $matches->map(fn (Memory $memory): string => "- {$memory->key}: {$memory->value}")->implode("\n");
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
