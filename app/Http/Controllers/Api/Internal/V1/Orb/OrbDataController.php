<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Actions\Orb\DeleteOrbData;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Delete everything Orb holds about a member; they confirm by sending confirm: true. */
final class OrbDataController extends Controller
{
    /** Delete it. */
    public function destroy(Request $request, Workspace $workspace, #[CurrentUser] User $user, DeleteOrbData $delete): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $request->validate(['confirm' => ['required', 'accepted']]);

        return ApiResponse::success([
            'deleted' => $delete->handle($workspace, $user),
            'kept' => ['Work saved in Orbit', 'Notes in your knowledge', 'Connected apps'],
        ], 'Orb\'s data about you is deleted.');
    }
}
