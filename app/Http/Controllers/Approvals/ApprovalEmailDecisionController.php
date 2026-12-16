<?php

declare(strict_types=1);

namespace App\Http\Controllers\Approvals;

use App\Actions\Approvals\ResolveApproval;
use App\Exceptions\Approvals\ApprovalClosed;
use App\Http\Controllers\Controller;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Approve or reject from the link in an approval email; the URL's signature stands in for signing in.
 *
 * Opening the link only shows the action, because mail scanners open links
 * on their own; the decision is the form's POST to the same signed URL.
 */
final class ApprovalEmailDecisionController extends Controller
{
    /** Show the action with its Approve and Reject buttons. */
    public function show(Request $request, Approval $approval): View
    {
        $user = $this->decider($request, $approval);

        return $this->page($approval, $user instanceof User ? null : 'You can no longer decide this one.', $user instanceof User ? $request->fullUrl() : null);
    }

    /** Record the decision. */
    public function store(Request $request, Approval $approval, ResolveApproval $resolve): View
    {
        $user = $this->decider($request, $approval);
        $decision = $request->string('decision')->toString();

        if (! $user instanceof User || ! in_array($decision, ['approve', 'reject'], true)) {
            return $this->page($approval, $user instanceof User ? 'Choose Approve or Reject.' : 'You can no longer decide this one.', $user instanceof User ? $request->fullUrl() : null);
        }

        $note = trim($request->string('note')->limit(1000, '')->toString());

        try {
            $approval = $resolve->handle($approval, $decision === 'approve', $user, $note === '' ? null : $note, channel: 'email');
        } catch (ApprovalClosed $closed) {
            return $this->page($approval->refresh(), $closed->getMessage(), null);
        }

        return $this->page($approval, $decision === 'approve' ? 'Approved. You can close this page.' : 'Rejected. You can close this page.', null);
    }

    /** Get the person the link was made for, while they may still decide it: the link skips signing in, so suspension is checked here. */
    private function decider(Request $request, Approval $approval): ?User
    {
        $user = User::query()->find($request->string('user')->toString());

        return $user instanceof User && ! $user->isSuspended() && ! $approval->workspace->isSuspended() && $approval->form === null && $approval->canBeDecidedBy($user) ? $user : null;
    }

    /** Render the page. */
    private function page(Approval $approval, ?string $notice, ?string $formUrl): View
    {
        return view('approvals.decide', [
            'approval' => $approval,
            'notice' => $notice,
            'formUrl' => $approval->isOpen() ? $formUrl : null,
        ]);
    }
}
