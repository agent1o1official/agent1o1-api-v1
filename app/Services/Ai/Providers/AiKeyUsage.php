<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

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

    /**
     * Get the key's calls and tokens over the last days, by model, busiest first, and why it last failed.
     *
     * @return array{days: int, calls: int, failed_calls: int, input_tokens: int, output_tokens: int, models: list<array{model: string, display_name: string, calls: int, failed_calls: int, input_tokens: int, output_tokens: int}>, last_failure: ?array{message: ?string, occurred_at: string}}
     */
    public function for(AiProviderCredential $credential): array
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
            ->map(fn (object $row): array => [
                'model' => Cast::string($row->model),
                'display_name' => $names->get(Cast::string($row->model)) ?? Cast::string($row->model),
                'calls' => Cast::int($row->calls),
                'failed_calls' => Cast::int($row->failed_calls),
                'input_tokens' => Cast::int($row->input_tokens),
                'output_tokens' => Cast::int($row->output_tokens),
            ])
            ->all());

        $failure = $this->calls($credential)->where('status', '!=', AiCallStatus::Ok)->latest('occurred_at')->first();

        return [
            'days' => self::DAYS,
            'calls' => array_sum(array_column($models, 'calls')),
            'failed_calls' => array_sum(array_column($models, 'failed_calls')),
            'input_tokens' => array_sum(array_column($models, 'input_tokens')),
            'output_tokens' => array_sum(array_column($models, 'output_tokens')),
            'models' => $models,
            'last_failure' => $failure === null ? null : ['message' => $failure->error_message, 'occurred_at' => $failure->occurred_at->toJSON()],
        ];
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
