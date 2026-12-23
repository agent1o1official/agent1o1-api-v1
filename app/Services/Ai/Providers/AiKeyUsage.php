<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Data\Ai\KeyModelUsage;
use App\Data\Ai\KeyUsage;
use App\Enums\Ai\AiCallStatus;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\ModelRoute;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;

/** Show what a workspace's own AI provider key was used for lately, from the call log. */
final class AiKeyUsage
{
    public const int DAYS = 30;

    /** Get the key's calls and tokens over the last days, by model, busiest first, and why it last failed. */
    public function for(AiProviderCredential $credential): KeyUsage
    {
        $names = ModelRoute::query()->with('modelCatalog')->where('execution_provider', $credential->execution_provider)->get()
            ->mapWithKeys(fn (ModelRoute $route): array => [$route->execution_model_id => $route->modelCatalog->display_name]);

        $models = array_values($this->calls($credential)
            ->toBase()
            ->selectRaw('model, count(*) as calls, sum(case when status <> ? then 1 else 0 end) as failed_calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens', [AiCallStatus::Ok->value])
            ->groupBy('model')
            ->orderByDesc('calls')
            ->orderBy('model')
            ->get()
            ->map(fn (object $row): KeyModelUsage => new KeyModelUsage(
                model: Cast::string($row->model),
                displayName: $names->get(Cast::string($row->model)) ?? Cast::string($row->model),
                calls: Cast::int($row->calls),
                failedCalls: Cast::int($row->failed_calls),
                inputTokens: Cast::int($row->input_tokens),
                outputTokens: Cast::int($row->output_tokens),
            ))
            ->all());

        $failure = $this->calls($credential)->where('status', '!=', AiCallStatus::Ok)->latest('occurred_at')->first();

        return new KeyUsage(self::DAYS, $models, $failure?->occurred_at, $failure?->error_message);
    }

    /**
     * Query the key's recent calls.
     *
     * @return Builder<AiCallEvent>
     */
    private function calls(AiProviderCredential $credential): Builder
    {
        return AiCallEvent::query()->where('ai_provider_credential_id', $credential->id)->where('occurred_at', '>=', now()->subDays(self::DAYS));
    }
}
