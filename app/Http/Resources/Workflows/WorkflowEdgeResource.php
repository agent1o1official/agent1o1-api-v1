<?php

declare(strict_types=1);

namespace App\Http\Resources\Workflows;

use App\Models\Workflows\WorkflowEdge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a draft connection.
 *
 * @mixin WorkflowEdge
 */
final class WorkflowEdgeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'from_node_id' => $this->from_node_id,
            'to_node_id' => $this->to_node_id,
            'condition' => $this->condition,
        ];
    }
}
