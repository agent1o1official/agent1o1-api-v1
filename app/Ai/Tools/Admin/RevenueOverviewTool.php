<?php

declare(strict_types=1);

namespace App\Ai\Tools\Admin;

use App\Services\Admin\Revenue\RevenueMetrics;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Gets monthly recurring revenue, paying subscriptions, new and churned revenue over the last days, in cents. */
final readonly class RevenueOverviewTool implements Tool
{
    /** Get the tool's name. */
    public function name(): string
    {
        return 'revenue_overview';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Gets monthly recurring revenue, paying subscriptions, new and churned revenue over the last days, in cents.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return json_encode(resolve(RevenueMetrics::class)->overview(max(1, min($request->integer('days', 30), 365))), JSON_PRETTY_PRINT) ?: '{}';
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
