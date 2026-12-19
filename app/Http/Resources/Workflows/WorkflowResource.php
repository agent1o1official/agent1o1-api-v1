<?php

declare(strict_types=1);

namespace App\Http\Resources\Workflows;

use App\Models\Workflows\Workflow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a workflow, with its draft steps and tags when loaded, and the list's extras when selected.
 *
 * @mixin Workflow
 */
final class WorkflowResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Workflow $workflow */
        $workflow = $this->resource;
        $attributes = $workflow->getAttributes();

        return [
            'id' => $this->id,
            'workspace_id' => $this->workspace_id,
            'folder_id' => $this->folder_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'status' => $this->status->value,
            'current_version_id' => $this->current_version_id,
            'has_unpublished_changes' => $this->has_unpublished_changes,
            'allow_slack_runs' => $this->allow_slack_runs,
            'graph_version' => $this->graph_version,
            'is_published' => $this->isPublished(),
            'nodes' => WorkflowNodeResource::collection($this->whenLoaded('nodes')),
            'edges' => WorkflowEdgeResource::collection($this->whenLoaded('edges')),
            'tags' => TagResource::collection($this->whenLoaded('tags')),
            'is_favorite' => $this->when(array_key_exists('is_favorite', $attributes), fn (): bool => (bool) $attributes['is_favorite']),
            'nodes_count' => $this->when(array_key_exists('nodes_count', $attributes), fn (): mixed => $attributes['nodes_count']),
            'node_types' => $this->when(array_key_exists('node_types', $attributes), fn (): mixed => $attributes['node_types']),
            'last_run_at' => $this->when(array_key_exists('last_run_at', $attributes), fn (): mixed => $attributes['last_run_at']),
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
        ];
    }
}
