<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Actions\Notifications\UpdateNotificationPreferences;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\UpdateNotificationPreferencesRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Notifications\AccountNotificationPreference;
use App\Models\Notifications\NotificationPreference;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Show and change where the signed-in user gets notifications: account-wide, or in a workspace. */
final class NotificationPreferenceController extends Controller
{
    /** List the user's saved settings; anything not listed, and any null field, uses the category's setting or the catalogue's default. */
    public function show(#[CurrentUser] User $user, ?Workspace $workspace = null): JsonResponse
    {
        return ApiResponse::success(['preferences' => $this->saved($user, $workspace)]);
    }

    /** Save changes to the settings. */
    public function update(UpdateNotificationPreferencesRequest $request, #[CurrentUser] User $user, UpdateNotificationPreferences $updateNotificationPreferences, ?Workspace $workspace = null): JsonResponse
    {
        $updateNotificationPreferences->handle($user, $workspace, $request->changes());

        return ApiResponse::success(['preferences' => $this->saved($user, $workspace)], 'Notification preferences saved.');
    }

    /**
     * Get the saved settings.
     *
     * @return list<array{key: string, in_app: ?bool, email: ?bool, email_digest: ?bool}>
     */
    private function saved(User $user, ?Workspace $workspace): array
    {
        $rows = $workspace instanceof Workspace
            ? NotificationPreference::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->get()
            : AccountNotificationPreference::query()->where('user_id', $user->id)->get();

        return array_values($rows->map(fn (AccountNotificationPreference|NotificationPreference $row): array => ['key' => $row->key, 'in_app' => $row->in_app, 'email' => $row->email, 'email_digest' => $row->email_digest])->all());
    }
}
