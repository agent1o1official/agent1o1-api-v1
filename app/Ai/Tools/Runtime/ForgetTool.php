<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Models\Runtime\Session;
use App\Services\Runtime\Memory\MemoryStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Delete a remembered fact. */
final readonly class ForgetTool implements Tool
{
    public const string NAME = 'forget';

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
        return 'Deletes a fact you remembered earlier, by its key. Use it when the person says something you remember is wrong or out of date and gives no replacement, or asks you to forget it. To change a fact, save the new value with remember under the same key instead.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return resolve(MemoryStore::class)->forget($this->session, $this->scope, $request->string('key')->toString());
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['key' => $schema->string()->required()];
    }
}
