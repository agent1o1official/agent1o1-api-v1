<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Models\Ai\AiProviderPause;
use App\Services\Integrations\Nodes\Cast;

/** Keep a reminder open while an AI provider is paused. */
final readonly class ProviderPaused implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'provider_paused';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return [];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        return array_values(AiProviderPause::query()->get()->map(fn (AiProviderPause $pause): AlertSignal => new AlertSignal('provider:'.Cast::string($pause->getAttribute('provider')), Cast::string($pause->getAttribute('provider')).' is paused: '.Cast::string($pause->getAttribute('reason')), ['provider' => $pause->getAttribute('provider')]))->all());
    }
}
