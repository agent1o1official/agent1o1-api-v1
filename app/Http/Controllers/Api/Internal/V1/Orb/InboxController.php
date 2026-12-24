<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Billing\Feature;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Orb\InboxUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Jobs\Orb\SortInboxJob;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Orb\Inbox;
use App\Models\Orb\InboxLabel;
use App\Models\Orb\InboxMessage;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Inbox\Inboxes;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Show and change how Orb sorts the member's mailbox; switching it on is what lets it label, archive and draft there. */
final class InboxController extends Controller
{
    public function __construct(private readonly Inboxes $inboxes) {}

    /** Show it, with the latest mail handled. */
    public function show(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        return ApiResponse::success(['inbox' => $this->present($this->inboxes->for($workspace, $user))]);
    }

    /**
     * Change it.
     *
     * @throws InboxUnavailable
     */
    public function update(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        /** @var array<string, mixed> $changes */
        $changes = $request->validate([
            'enabled' => ['sometimes', 'boolean:strict'],
            'app' => ['sometimes', 'nullable', Rule::in(Inboxes::APPS)],
            'draft_replies' => ['sometimes', 'boolean:strict'],
            'known_senders_only' => ['sometimes', 'boolean:strict'],
            'skip_labelled' => ['sometimes', 'boolean:strict'],
            'drafting_instructions' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);
        $inbox = $this->inboxes->for($workspace, $user);
        $inbox->fill($changes);
        $switchedOn = $inbox->enabled && $inbox->isDirty('enabled');

        if ($switchedOn && ! ($workspace->currentPlan()?->hasFeature(Feature::SmartInbox) ?? false)) {
            throw new InboxUnavailable('Smart Inbox is not on your plan. Upgrade to switch it on.');
        }

        if ($inbox->enabled && ! $this->inboxes->account($inbox) instanceof ConnectorCredential) {
            throw new InboxUnavailable('Connect your own Gmail or Outlook in Apps first.');
        }

        if ($inbox->isDirty('app')) {
            $inbox->labels()->update(['provider_label_id' => null]);
        }

        if ($switchedOn) {
            $inbox->fill(['enabled_at' => now(), 'last_checked_at' => null, 'last_error' => null]);
        }

        $inbox->save();

        if ($switchedOn) {
            dispatch(new SortInboxJob($inbox->id));
        }

        return ApiResponse::success(['inbox' => $this->present($inbox->refresh())], 'Saved.');
    }

    /**
     * Show the settings, labels and latest mail.
     *
     * @return array<string, mixed>
     */
    private function present(Inbox $inbox): array
    {
        $account = $this->inboxes->account($inbox);

        return [
            ...$inbox->only(['enabled', 'app', 'draft_replies', 'known_senders_only', 'skip_labelled', 'drafting_instructions', 'last_checked_at', 'last_error']),
            'connected' => $account?->connector->key,
            'labels' => $inbox->labels()->get()->map(fn (InboxLabel $label): array => $label->only(['id', 'key', 'name', 'definition', 'color', 'archives', 'enabled', 'position']))->all(),
            'recent' => $inbox->messages()->latest()->limit(30)->get()->map(fn (InboxMessage $message): array => $message->only(['id', 'from', 'subject', 'snippet', 'received_at', 'status', 'labels', 'archived', 'note', 'reply', 'reply_status']))->all(),
        ];
    }
}
