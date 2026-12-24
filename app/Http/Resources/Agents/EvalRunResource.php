<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Agents\AgentEvalResult;
use App\Models\Agents\AgentEvalRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An eval run, with each case's result when loaded.
 *
 * @mixin AgentEvalRun
 */
final class EvalRunResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'suite_id' => $this->suite_id,
            'version' => $this->whenLoaded('version', fn (): ?int => $this->version?->version),
            'status' => $this->status->value,
            'trigger' => $this->trigger->value,
            'total' => $this->total,
            'passed' => $this->passed,
            'failed' => $this->failed,
            'regressed' => $this->regressed,
            'results' => $this->whenLoaded('results', fn (): array => $this->results->map(fn (AgentEvalResult $result): array => [
                'case_id' => $result->case_id,
                'case_name' => $result->case_name,
                'status' => $result->status->value,
                'output' => $result->output,
                'tool_calls' => $result->tool_calls ?? [],
                'assertions' => $result->assertions ?? [],
                'error' => $result->error,
                'conversation_id' => $result->conversation_id,
            ])->all()),
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
        ];
    }
}
