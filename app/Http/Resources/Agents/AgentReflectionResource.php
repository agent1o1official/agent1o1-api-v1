<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Agents\AgentReflection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A proposed improvement, with the conversations that support it.
 *
 * @mixin AgentReflection
 */
final class AgentReflectionResource extends JsonResource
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
            'type' => $this->type->value,
            'title' => $this->title,
            'rationale' => $this->rationale,
            'proposed_text' => $this->proposed_text,
            'target_skill_id' => $this->target_skill_id,
            'evidence' => $this->evidence ?? [],
            'confidence' => $this->confidence,
            'support_count' => $this->support_count,
            'status' => $this->status->value,
            'decided_at' => $this->decided_at,
            'created_at' => $this->created_at,
        ];
    }
}
