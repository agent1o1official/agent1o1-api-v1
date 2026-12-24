<?php

declare(strict_types=1);

namespace App\Services\Ai\Usage;

use App\Data\Ai\ModelRates;
use App\Data\Ai\TokenUsage;
use App\Services\Ai\Catalog\ModelPrices;
use Laravel\Pulse\Facades\Pulse;

/**
 * Turn model usage into credits.
 *
 * A call on the platform's key pays its real dollar cost in credits, plus tool
 * calls, compute time and an orchestration fee. A call on the workspace's own
 * key pays no model cost, only tool calls, compute and its own fee, which is
 * charged on what the model would have cost.
 *
 * A usage record holds the token counts, the provider and model, and
 * optionally tool_call_count, duration_seconds and own_key.
 */
final readonly class CreditMeter
{
    private const int TOKENS_PER_CREDIT = 1000;

    private const int MINIMUM_COMPUTE_CREDITS = 1;

    private const int CREDITS_PER_NODE_RUN = 1;

    private const int TYPICAL_PROMPT_TOKENS = 2000;

    private const int TYPICAL_COMPLETION_TOKENS = 500;

    public function __construct(
        private ModelPrices $prices,
        private UsagePricer $pricer,
    ) {}

    /**
     * Price one chat turn or model call, broken into its parts.
     *
     * @param  array<string, mixed>  $usage
     *
     * @return array{reasoning: int, tool_calls: int, compute: int, orchestration: int, waived_reasoning: int, total: int}
     */
    public function chatTurn(array $usage): array
    {
        $toolCalls = (is_numeric($usage['tool_call_count'] ?? null) ? (int) $usage['tool_call_count'] : 0) * config()->integer('ai.pricing.credits_per_tool_call', 1);
        $compute = $this->compute(is_numeric($usage['duration_seconds'] ?? null) ? (float) $usage['duration_seconds'] : null);

        if (($usage['own_key'] ?? false) === true) {
            $waived = $this->tokenCredits($usage, record: false);
            $orchestration = $this->roundUp(($waived + $toolCalls + $compute) * config()->float('ai.pricing.own_key_fee_rate', 0.16));

            return ['reasoning' => 0, 'tool_calls' => $toolCalls, 'compute' => $compute, 'orchestration' => $orchestration, 'waived_reasoning' => $waived, 'total' => $toolCalls + $compute + $orchestration];
        }

        $reasoning = $this->tokenCredits($usage);
        $subtotal = $reasoning + $toolCalls + $compute;
        $orchestration = $this->roundUp($subtotal * config()->float('ai.pricing.orchestration_fee_rate', 0.08));

        return ['reasoning' => $reasoning, 'tool_calls' => $toolCalls, 'compute' => $compute, 'orchestration' => $orchestration, 'waived_reasoning' => 0, 'total' => $subtotal + $orchestration];
    }

    /**
     * Price a workflow step: one credit, the step's own surcharge, and the model tokens it used.
     *
     * Workflow steps carry no orchestration fee, and a step on the workspace's own key pays no model tokens.
     *
     * @param  ?array<string, mixed>  $usage
     */
    public function nodeRun(string $type, ?array $usage = null): int
    {
        return self::CREDITS_PER_NODE_RUN + config()->integer("billing.node_costs.{$type}", 0) + ($usage === null || ($usage['own_key'] ?? false) === true ? 0 : $this->tokenCredits($usage));
    }

    /**
     * Price tokens alone, such as an embeddings call.
     *
     * @param  array<string, mixed>  $usage
     */
    public function tokens(array $usage): int
    {
        return $this->tokenCredits($usage);
    }

    /** Estimate what a typical message costs on a model, for the model picker. */
    public function estimateMessage(?string $provider, ?string $model, bool $ownKey = false): int
    {
        return $this->chatTurn([
            'input_tokens' => self::TYPICAL_PROMPT_TOKENS,
            'output_tokens' => self::TYPICAL_COMPLETION_TOKENS,
            'provider' => $provider,
            'model' => $model,
            'own_key' => $ownKey,
        ])['total'];
    }

    /**
     * Get what a call cost the platform in dollars, and how trustworthy that price is.
     *
     * @param  array<string, mixed>  $usage
     *
     * @return array{usd: float, priced: bool, status: string, version_id: ?string}
     */
    public function providerCost(array $usage): array
    {
        $provider = is_string($usage['provider'] ?? null) ? $usage['provider'] : null;
        $model = is_string($usage['model'] ?? null) ? $usage['model'] : null;

        if ($provider === null) {
            return ['usd' => 0.0, 'priced' => false, 'status' => 'none', 'version_id' => null];
        }

        if (($usage['own_key'] ?? false) === true) {
            return ['usd' => 0.0, 'priced' => true, 'status' => 'own_key', 'version_id' => null];
        }

        $rates = $this->prices->for($provider, $model);

        return [
            'usd' => round($this->pricer->dollars(TokenUsage::fromArray($usage), $rates ?? $this->prices->fallbackFor($provider, $model)), 8),
            'priced' => $rates instanceof ModelRates,
            'status' => $rates?->status->value ?? 'unpriced',
            'version_id' => $rates?->versionId,
        ];
    }

    /**
     * Price the model tokens of a call; an unpriced model pays its fallback price and is counted in Pulse.
     *
     * @param  array<string, mixed>  $usage
     */
    private function tokenCredits(array $usage, bool $record = true): int
    {
        $provider = is_string($usage['provider'] ?? null) ? $usage['provider'] : null;
        $model = is_string($usage['model'] ?? null) ? $usage['model'] : null;
        $tokens = TokenUsage::fromArray($usage);

        if ($provider === null) {
            return (int) ceil($tokens->totalTokens() / self::TOKENS_PER_CREDIT);
        }

        $rates = $this->prices->for($provider, $model);

        if (! $rates instanceof ModelRates) {
            if ($record) {
                Pulse::record('ai_unpriced_call', "{$provider}:".($model ?? 'unknown'))->count();
            }

            $rates = $this->prices->fallbackFor($provider, $model);
        }

        return $this->roundUp($this->pricer->dollars($tokens, $rates) / config()->float('billing.credit_value_usd', 0.005));
    }

    /** Round up to whole credits, without float noise such as 7.000000000000001 adding one. */
    private function roundUp(float $credits): int
    {
        return (int) ceil(round($credits, 9));
    }

    /** Price compute time: five credits a minute, at least one. */
    private function compute(?float $durationSeconds): int
    {
        return $durationSeconds === null
            ? self::MINIMUM_COMPUTE_CREDITS
            : max(self::MINIMUM_COMPUTE_CREDITS, (int) ceil($durationSeconds / 60 * config()->integer('ai.pricing.compute_credits_per_minute', 5)));
    }
}
