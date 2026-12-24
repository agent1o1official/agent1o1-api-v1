<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\OrbSettings;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** A member's privacy choices for Orb: whether it may search their past chats, and whether it may learn their writing style. */
final class PrivacySettingsController extends Controller
{
    /** Show them. */
    public function show(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        return ApiResponse::success(['privacy' => $this->present(OrbSettings::for($workspace->id, $user->id))]);
    }

    /** Change them. */
    public function update(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        /** @var array<string, mixed> $changes */
        $changes = $request->validate(['chat_search_enabled' => ['sometimes', 'boolean'], 'style_learning' => ['sometimes', 'nullable', 'boolean']]);
        $settings = OrbSettings::for($workspace->id, $user->id);
        $settings->fill($changes)->save();

        return ApiResponse::success(['privacy' => $this->present($settings)], 'Saved.');
    }

    /**
     * Get the choices as shown; a style choice of null means Orb hasn't asked yet.
     *
     * @return array{chat_search_enabled: bool, style_learning: ?bool}
     */
    private function present(OrbSettings $settings): array
    {
        return ['chat_search_enabled' => $settings->chat_search_enabled, 'style_learning' => $settings->style_learning];
    }
}
