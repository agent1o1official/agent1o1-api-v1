<?php

declare(strict_types=1);

namespace App\Http\Resources\Approvals;

use App\Enums\Approvals\ApprovalStatus;
use App\Models\Approvals\Approval;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show an approval: what it asks, where the work would go, the advice, and the decision.
 *
 * @mixin Approval
 */
final class ApprovalResource extends JsonResource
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
            'source' => $this->source->value,
            'status' => $this->status->value,
            'open' => $this->isOpen(),
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'run_id' => $this->run_id,
            'node_run_id' => $this->node_run_id,
            'workflow_id' => $this->relationLoaded('run') ? $this->run?->workflow_id : null,
            'workflow_name' => $this->workflowName(),
            'title' => $this->title,
            'summary' => $this->summary,
            'destination' => $this->destination,
            'recipients' => $this->recipients ?? [],
            'content_preview' => $this->content_preview,
            'payload' => $this->payload,
            'form' => $this->form,
            'recommendation' => $this->recommendation?->value,
            'recommendation_reason' => $this->recommendation_reason,
            'safety_verdict' => $this->safety_verdict,
            'approver_ids' => $this->approver_ids ?? [],
            'requested_by' => $this->requested_by,
            'requested_at' => $this->requested_at,
            'waiting_seconds' => $this->status === ApprovalStatus::Pending ? (int) $this->requested_at->diffInSeconds(now()) : null,
            'expires_at' => $this->expires_at,
            'decided_by' => $this->decided_by,
            'decided_at' => $this->decided_at,
            'decision' => in_array($this->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true) ? $this->status->value : null,
            'message' => $this->decision_note,
            'inputs' => $this->decision_inputs,
            'edited_arguments' => $this->edited_arguments,
            'decision_channel' => $this->decision_channel,
        ];
    }

    /** Get the name of the workflow that is waiting, when the controller named it. */
    private function workflowName(): ?string
    {
        $name = $this->resource instanceof Approval ? $this->resource->getAttributes()['workflow_name'] ?? null : null;

        return is_string($name) ? $name : null;
    }
}
