<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Exceptions\Orb\InboxUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\Inbox;
use App\Models\Orb\InboxLabel;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Inbox\Inboxes;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Add, change and remove the labels Orb files the member's mail under; mail already filed keeps them. */
final class InboxLabelController extends Controller
{
    private const int MAX_LABELS = 20;

    public function __construct(private readonly Inboxes $inboxes) {}

    /** Add one. */
    public function store(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $inbox = $this->inboxes->for($workspace, $user);
        abort_if($inbox->labels()->count() >= self::MAX_LABELS, 422, 'You can have up to '.self::MAX_LABELS.' labels.');

        /** @var array<string, mixed> $fields */
        $fields = $request->validate($this->rules($inbox, null));
        $label = $inbox->labels()->create([...$fields, 'position' => $inbox->labels()->count()]);

        return ApiResponse::created(['label' => $this->present($label->refresh())], 'Label added.');
    }

    /**
     * Change one, in the mailbox too when its name changes.
     *
     * @throws InboxUnavailable
     */
    public function update(Request $request, Workspace $workspace, InboxLabel $label, #[CurrentUser] User $user): JsonResponse
    {
        $inbox = $this->authorizeLabel($workspace, $label, $user);

        /** @var array<string, mixed> $changes */
        $changes = $request->validate($this->rules($inbox, $label));

        if ($request->filled('name')) {
            $this->inboxes->rename($inbox, $label, $request->string('name')->toString());
        }

        $label->update(array_diff_key($changes, ['name' => true]));

        return ApiResponse::success(['label' => $this->present($label)], 'Saved.');
    }

    /** Remove one. */
    public function destroy(Workspace $workspace, InboxLabel $label, #[CurrentUser] User $user): Response
    {
        $this->authorizeLabel($workspace, $label, $user);
        $label->delete();

        return ApiResponse::noContent();
    }

    /**
     * Get the rules for a label's fields.
     *
     * @return array<string, mixed>
     */
    private function rules(Inbox $inbox, ?InboxLabel $label): array
    {
        $needed = $label instanceof InboxLabel ? 'sometimes' : 'required';

        return [
            'name' => [$needed, 'string', 'max:60', Rule::unique('orb_inbox_labels', 'name')->where('inbox_id', $inbox->id)->ignore($label?->id)],
            'definition' => [$needed, 'string', 'max:500'],
            'color' => ['sometimes', 'nullable', 'string', 'max:20'],
            'archives' => ['sometimes', 'boolean:strict'],
            'enabled' => ['sometimes', 'boolean:strict'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:100'],
        ];
    }

    /** Check the label is the member's, getting their inbox. */
    private function authorizeLabel(Workspace $workspace, InboxLabel $label, User $user): Inbox
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $inbox = $this->inboxes->for($workspace, $user);
        abort_if($label->inbox_id !== $inbox->id, 404);

        return $inbox;
    }

    /**
     * Show a label.
     *
     * @return array<string, mixed>
     */
    private function present(InboxLabel $label): array
    {
        return $label->only(['id', 'key', 'name', 'definition', 'color', 'archives', 'enabled', 'position']);
    }
}
