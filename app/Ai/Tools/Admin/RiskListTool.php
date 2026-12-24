<?php

declare(strict_types=1);

namespace App\Ai\Tools\Admin;

use App\Services\Admin\Intelligence\Risks;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Lists customers at risk: losing money, likely to churn, ready to upgrade, or possibly abusing free use. */
final readonly class RiskListTool implements Tool
{
    /** Get the tool's name. */
    public function name(): string
    {
        return 'risk_list';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Lists customers at risk: losing money, likely to churn, ready to upgrade, or possibly abusing free use.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        return json_encode(array_slice(resolve(Risks::class)->list($request->string('list')->toString()), 0, 25), JSON_PRETTY_PRINT) ?: '{}';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['list' => $schema->string()->enum(['margin-at-risk', 'churn', 'upgrade', 'abuse'])->required()];
    }
}
