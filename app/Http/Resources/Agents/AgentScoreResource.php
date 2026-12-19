<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Agents\AgentScore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * How one conversation went.
 *
 * @mixin AgentScore
 */
final class AgentScoreResource extends JsonResource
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
            'grade' => $this->grade->value,
            'outcome' => $this->getAttribute('outcome'),
            'sentiment' => $this->getAttribute('sentiment'),
            'summary' => $this->summary,
            'criteria' => $this->criteria ?? [],
            'tags' => $this->tags ?? [],
            'data' => (object) ($this->data ?? []),
            'scored_at' => $this->scored_at,
        ];
    }
}
