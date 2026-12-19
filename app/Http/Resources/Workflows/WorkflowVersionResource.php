<?php

declare(strict_types=1);

namespace App\Http\Resources\Workflows;

use App\Models\Workflows\WorkflowVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a published version, with its graphs when they were loaded.
 *
 * @mixin WorkflowVersion
 */
final class WorkflowVersionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var WorkflowVersion $version */
        $version = $this->resource;
        $hasGraphs = array_key_exists('graph', $version->getAttributes());

        return [
            'id' => $this->id,
            'workflow_id' => $this->workflow_id,
            'version' => $this->version,
            'graph' => $this->when($hasGraphs, fn (): array => $version->graph),
            'editor_graph' => $this->when($hasGraphs, fn (): array => $version->editorGraph()),
            'notes' => $this->notes,
            'published_by' => $this->published_by,
            'publisher' => $this->whenLoaded('publisher', fn (): ?array => $version->publisher === null ? null : ['id' => $version->publisher->id, 'name' => $version->publisher->name]),
            'runs_count' => $this->whenCounted('runs'),
            'created_at' => $this->created_at,
        ];
    }
}
