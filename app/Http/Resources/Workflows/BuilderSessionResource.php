<?php

declare(strict_types=1);

namespace App\Http\Resources\Workflows;

use App\Models\Workflows\WorkflowBuilderSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A builder session; the draft only when the query selected it.
 *
 * @mixin WorkflowBuilderSession
 */
final class BuilderSessionResource extends JsonResource
{
    public const array LIST_COLUMNS = ['id', 'workspace_id', 'user_id', 'workflow_id', 'workflow_graph_hash', 'title', 'draft_lock_version', 'status', 'last_activity_at', 'created_at', 'updated_at'];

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
            'workspace_id' => $this->workspace_id,
            'user_id' => $this->user_id,
            'workflow_id' => $this->workflow_id,
            'title' => $this->title,
            'draft_graph' => $this->whenHas('draft_graph', fn (): array => $this->currentGraph()),
            'draft_lock_version' => $this->draft_lock_version,
            'status' => $this->status->value,
            'last_activity_at' => $this->last_activity_at,
            'messages' => BuilderMessageResource::collection($this->whenLoaded('messages')),
            'messages_count' => $this->whenCounted('messages'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
