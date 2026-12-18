<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Agents\AgentPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A plan a person approved, and how far it got.
 *
 * @mixin AgentPlan
 */
final class AgentPlanResource extends JsonResource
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
            'conversation_id' => $this->conversation_id,
            'goal' => $this->goal,
            'status' => $this->status->value,
            'steps' => array_map(fn (array $step, int $index): array => [
                'index' => $index,
                'tool' => $step['tool'],
                'summary' => $step['summary'],
                'arguments' => (object) $step['arguments'],
                'state' => match (true) {
                    $step['skipped'] ?? false => 'skipped',
                    $step['done'] => 'done',
                    default => 'pending',
                },
            ], $this->steps, array_keys($this->steps)),
            'created_at' => $this->created_at,
        ];
    }
}
