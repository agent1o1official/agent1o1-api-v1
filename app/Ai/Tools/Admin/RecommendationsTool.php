<?php

declare(strict_types=1);

namespace App\Ai\Tools\Admin;

use App\Models\Admin\AdminRecommendation;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Lists the open recommended actions for the analyst to point at; it cannot act on them, a person does that from the recommendations page. */
final readonly class RecommendationsTool implements Tool
{
    private const int LIMIT = 25;

    /** Get the tool's name. */
    public function name(): string
    {
        return 'recommendations';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Lists the open recommended actions, newest evidence first, each with its detail and figures.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $open = AdminRecommendation::query()->where('status', 'open')->latest('last_seen_at')->limit(self::LIMIT)->get(['kind', 'title', 'detail', 'data', 'last_seen_at']);

        return $open->isEmpty() ? 'There are no open recommendations.' : (json_encode($open->toArray(), JSON_PRETTY_PRINT) ?: '[]');
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
