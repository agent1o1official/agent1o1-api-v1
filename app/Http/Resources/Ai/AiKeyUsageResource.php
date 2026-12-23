<?php

declare(strict_types=1);

namespace App\Http\Resources\Ai;

use App\Data\Ai\KeyModelUsage;
use App\Data\Ai\KeyUsage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show what an AI provider key was used for lately, by model, and why it last failed.
 *
 * @property KeyUsage $resource
 */
final class AiKeyUsageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $usage = $this->resource;

        return [
            'days' => $usage->days,
            'calls' => $usage->calls(),
            'failed_calls' => $usage->failedCalls(),
            'input_tokens' => $usage->inputTokens(),
            'output_tokens' => $usage->outputTokens(),
            'models' => array_map(fn (KeyModelUsage $model): array => [
                'model' => $model->model,
                'display_name' => $model->displayName,
                'calls' => $model->calls,
                'failed_calls' => $model->failedCalls,
                'input_tokens' => $model->inputTokens,
                'output_tokens' => $model->outputTokens,
            ], $usage->models),
            'last_failure' => $usage->lastFailedAt === null ? null : ['message' => $usage->lastFailure, 'occurred_at' => $usage->lastFailedAt],
        ];
    }
}
