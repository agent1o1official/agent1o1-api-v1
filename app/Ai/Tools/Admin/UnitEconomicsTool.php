<?php

declare(strict_types=1);

namespace App\Ai\Tools\Admin;

use App\Services\Admin\Intelligence\UnitEconomics;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Gets revenue against AI cost and margin for the platform, by plan and for the lowest-margin customers, in cents. */
final readonly class UnitEconomicsTool implements Tool
{
    /** Get the tool's name. */
    public function name(): string
    {
        return 'unit_economics';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Gets revenue against AI cost and margin for the platform, by plan and for the lowest-margin customers, in cents.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $days = max(1, min($request->integer('days', 30), 365));
        $economics = resolve(UnitEconomics::class);

        return json_encode(['overview' => $economics->overview($days), 'plans' => $economics->plans($days), 'lowest_margin_customers' => $economics->customers($days, 10)], JSON_PRETTY_PRINT) ?: '{}';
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
