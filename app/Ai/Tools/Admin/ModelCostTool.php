<?php

declare(strict_types=1);

namespace App\Ai\Tools\Admin;

use App\Services\Admin\Intelligence\EconomicsDetail;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Gets AI cost by provider and model, and by product feature, over the last days. */
final readonly class ModelCostTool implements Tool
{
    /** Get the tool's name. */
    public function name(): string
    {
        return 'model_costs';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Gets AI cost by provider and model, and by product feature, over the last days.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $days = max(1, min($request->integer('days', 30), 365));
        $detail = resolve(EconomicsDetail::class);

        return json_encode(['models' => array_slice($detail->models($days), 0, 20), 'features' => $detail->features($days)], JSON_PRETTY_PRINT) ?: '{}';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['days' => $schema->integer()->description('How many days back, 1 to 365.')];
    }
}
