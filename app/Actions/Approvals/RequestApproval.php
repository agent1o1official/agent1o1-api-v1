<?php

declare(strict_types=1);

namespace App\Actions\Approvals;

use App\Data\Approvals\NewApproval;
use App\Events\Approvals\ApprovalRequested;
use App\Models\Approvals\Approval;
use App\Services\Approvals\ApprovalForm;
use Illuminate\Support\Facades\DB;

/** Ask for a decision before work goes on. */
final readonly class RequestApproval
{
    /** Record the approval and tell its approvers, or return the one already asked for the same thing. */
    public function handle(NewApproval $request): Approval
    {
        if ($request->dedupeKey !== null) {
            $existing = Approval::query()->where('dedupe_key', $request->dedupeKey)->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $approval = Approval::query()->create([
            'workspace_id' => $request->workspace->id,
            'source' => $request->source,
            'subject_type' => $request->subject?->getMorphClass(),
            'subject_id' => $request->subject?->getKey(),
            'run_id' => $request->run->id ?? $request->nodeRun?->run_id,
            'node_run_id' => $request->nodeRun?->id,
            'dedupe_key' => $request->dedupeKey,
            'title' => mb_substr($request->title, 0, 300),
            'summary' => $request->summary,
            'destination' => $request->destination === null ? null : mb_substr($request->destination, 0, 500),
            'recipients' => $request->recipients === [] ? null : $request->recipients,
            'content_preview' => $request->contentPreview,
            'payload' => $request->payload === [] ? null : $request->payload,
            'form' => $this->form($request->form),
            'recommendation' => $request->recommendation,
            'recommendation_reason' => $request->recommendationReason,
            'safety_verdict' => $request->safetyVerdict,
            'approver_ids' => $request->approverIds === [] ? null : $request->approverIds,
            'requested_by' => $request->requestedBy?->id,
            'requested_at' => now(),
            'expires_at' => $request->expiresAt,
        ]);

        // Nobody is told of an approval that might still be rolled back.
        DB::afterCommit(fn () => event(new ApprovalRequested($approval)));

        return $approval;
    }

    /**
     * Fix the form as it stands now, so a later edit cannot change a decision already waiting.
     *
     * @param  array<string, mixed>|null  $form
     *
     * @return array{title: ?string, instructions: ?string, fields: list<array{key: string, label: string, type: string, required: bool, options: list<string>, help: ?string, default: mixed}>}|null
     */
    private function form(?array $form): ?array
    {
        if ($form === null) {
            return null;
        }

        $title = is_string($form['title'] ?? null) && trim($form['title']) !== '' ? mb_substr(trim($form['title']), 0, 300) : null;
        $instructions = is_string($form['instructions'] ?? null) && trim($form['instructions']) !== '' ? mb_substr(trim($form['instructions']), 0, 5000) : null;
        $fields = ApprovalForm::fields($form);

        return $title === null && $instructions === null && $fields === [] ? null : ['title' => $title, 'instructions' => $instructions, 'fields' => $fields];
    }
}
