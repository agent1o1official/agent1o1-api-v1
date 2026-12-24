<?php

declare(strict_types=1);

namespace App\Http\Resources\Workflows;

use App\Models\Auth\User;
use App\Models\Workflows\WorkflowPublishRequest;
use App\Models\Workflows\WorkflowVersion;
use App\Services\Workflows\PublishRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A request to review a workflow's changes; the reviewed copy only when the query selected it.
 *
 * @mixin WorkflowPublishRequest
 */
final class WorkflowPublishRequestResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var WorkflowPublishRequest $publishRequest */
        $publishRequest = $this->resource;
        $hasGraph = array_key_exists('editor_graph', $publishRequest->getAttributes());
        $user = $request->user();
        $comparable = $hasGraph && $this->isPending() && $this->relationLoaded('workflow');

        return [
            'id' => $this->id,
            'workflow_id' => $this->workflow_id,
            'status' => $this->status->value,
            'notes' => $this->notes,
            'editor_graph' => $this->when($hasGraph, fn (): array => $this->editor_graph),
            'workflow' => $this->when(! $hasGraph && $this->relationLoaded('workflow'), fn (): array => ['id' => $this->workflow->id, 'name' => $this->workflow->name]),
            'requester' => $this->whenLoaded('requester', fn (): ?array => $this->person($this->requester)),
            'reviewer' => $this->whenLoaded('reviewer', fn (): ?array => $this->person($this->reviewer)),
            'reviewed_at' => $this->reviewed_at,
            'review_notes' => $this->review_notes,
            'base_version' => $this->whenLoaded('baseVersion', fn (): ?array => $this->version($this->baseVersion)),
            'published_version' => $this->whenLoaded('publishedVersion', fn (): ?array => $this->version($this->publishedVersion)),
            'draft_changed_since' => $this->when($comparable, fn (): bool => $this->workflow->publishFingerprint() !== $this->graph_fingerprint),
            'live_version_changed_since' => $this->when($comparable, fn (): bool => $this->workflow->current_version_id !== $this->base_version_id),
            'can_review' => $user instanceof User && $this->isPending() && resolve(PublishRequests::class)->canReview($publishRequest, $user),
            'can_withdraw' => $user instanceof User && $this->isPending() && $this->requested_by === $user->id,
            'created_at' => $this->created_at,
        ];
    }

    /**
     * Get a person's id and name.
     *
     * @return array{id: string, name: string}|null
     */
    private function person(?User $user): ?array
    {
        return $user instanceof User ? ['id' => $user->id, 'name' => $user->name] : null;
    }

    /**
     * Get a version's id and number.
     *
     * @return array{id: string, version: int}|null
     */
    private function version(?WorkflowVersion $version): ?array
    {
        return $version instanceof WorkflowVersion ? ['id' => $version->id, 'version' => $version->version] : null;
    }
}
