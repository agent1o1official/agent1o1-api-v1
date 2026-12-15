<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Runtime\ToolCall;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * Show an action an agent asked to take to a public API caller, enough to build an approval step on.
 *
 * @mixin ToolCall
 */
final class PublicAgentActionResource extends JsonResource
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
            'tool_name' => $this->tool,
            'effect' => $this->effect?->value,
            'arguments' => $this->arguments,
            'status' => $this->status->value,
            'reason' => $this->approval?->recommendation_reason,
            'risk' => $this->approval->safety_verdict['level'] ?? null,
            'requested_at' => $this->approval?->requested_at,
            'expires_at' => $this->approval?->expires_at,
            'decided_at' => $this->approval?->decided_at,
            'created_at' => $this->created_at,
        ];
    }
}
