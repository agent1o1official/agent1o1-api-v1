<?php

declare(strict_types=1);

namespace App\Ai\Tools\Admin;

use App\Services\Admin\Intelligence\Forecasts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Projects revenue, AI spend or margin ahead, or lists workspaces about to run out of credits. */
final readonly class ForecastTool implements Tool
{
    /** Get the tool's name. */
    public function name(): string
    {
        return 'forecast';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Projects revenue, AI spend or margin ahead, or lists workspaces about to run out of credits.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $forecasts = resolve(Forecasts::class);
        $days = max(1, min($request->integer('days', 30), 90));

        return json_encode(match ($request->string('kind')->toString()) {
            'spend' => $forecasts->aiSpend($days),
            'margin' => $forecasts->margin($days),
            'credit-run-out' => $forecasts->creditRunOut($days),
            default => $forecasts->mrr($days),
        }, JSON_PRETTY_PRINT) ?: '{}';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['kind' => $schema->string()->enum(['revenue', 'spend', 'margin', 'credit-run-out'])->required(), 'days' => $schema->integer()->description('How many days ahead, 1 to 90.')];
    }
}
