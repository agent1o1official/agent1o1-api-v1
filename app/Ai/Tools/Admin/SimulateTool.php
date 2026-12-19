<?php

declare(strict_types=1);

namespace App\Ai\Tools\Admin;

use App\Models\Billing\Plan;
use App\Services\Admin\Intelligence\PricingSimulator;
use App\Services\Admin\Intelligence\RoutingSimulator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Run the pricing or model-routing simulator for the analyst; both only replay real usage and change nothing. */
final readonly class SimulateTool implements Tool
{
    /** Get the tool's name. */
    public function name(): string
    {
        return 'simulate';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'What-if analysis on real usage, changing nothing. "pricing": give one plan\'s slug and a new monthly price in cents and/or monthly credits, and see revenue, cost and margin. '
            .'"routing": give a model\'s provider and id and another\'s, and see what its recent usage would cost on the other.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $days = max(1, min(365, $request->integer('days', 30)));

        if ($request->string('kind')->toString() === 'routing') {
            $result = resolve(RoutingSimulator::class)->simulate($request->string('from_provider')->toString(), $request->string('from_model')->toString(), $request->string('to_provider')->toString(), $request->string('to_model')->toString(), null, $days);

            return json_encode($result, JSON_PRETTY_PRINT) ?: '{}';
        }

        $plan = Plan::query()->where('slug', $request->string('plan')->toString())->first();

        if (! $plan instanceof Plan) {
            return 'There is no plan with that slug.';
        }

        $proposal = array_filter(['price_monthly' => $request->filled('price_monthly') ? $request->integer('price_monthly') : null, 'credits_monthly' => $request->filled('credits_monthly') ? $request->integer('credits_monthly') : null], fn (?int $value): bool => $value !== null);

        if ($proposal === []) {
            return 'Give a new monthly price or monthly credits to try.';
        }

        return json_encode(resolve(PricingSimulator::class)->simulate([$plan->id => $proposal], $days), JSON_PRETTY_PRINT) ?: '{}';
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(['pricing', 'routing'])->required(),
            'days' => $schema->integer()->description('How many recent days to replay; 30 when not given.'),
            'plan' => $schema->string()->description('pricing: the plan\'s slug, such as pro.'),
            'price_monthly' => $schema->integer()->description('pricing: the new monthly price in cents.'),
            'credits_monthly' => $schema->integer()->description('pricing: the new monthly credits.'),
            'from_provider' => $schema->string(),
            'from_model' => $schema->string(),
            'to_provider' => $schema->string(),
            'to_model' => $schema->string(),
        ];
    }
}
