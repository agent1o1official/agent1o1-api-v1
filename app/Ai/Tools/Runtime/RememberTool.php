<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Models\Runtime\Session;
use App\Services\Runtime\Memory\MemoryStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Save or update a durable fact about the member. */
final readonly class RememberTool implements Tool
{
    public const string NAME = 'remember';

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
        return 'Saves or updates a durable fact you will recall in every future conversation with this person. Use it whenever they tell you something about themselves, their work or their preferences, or ask you to remember something. Use a short, stable snake_case key (e.g. "preferred_name") so saving it again updates the fact instead of duplicating it.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return resolve(MemoryStore::class)->remember($this->session, $this->scope, $request->string('key')->toString(), $request->string('value')->toString(), $request->string('type', 'fact')->toString());
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'key' => $schema->string()->required(),
            'value' => $schema->string()->required(),
            'type' => $schema->string()->description('fact, preference or instruction.'),
        ];
    }
}
