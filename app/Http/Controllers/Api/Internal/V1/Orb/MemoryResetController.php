<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Actions\Orb\ResetMemory;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Make Orb forget everything it remembers about a member; they confirm by sending confirm: true. */
final class MemoryResetController extends Controller
{
    /** Reset it. */
    public function destroy(Request $request, Workspace $workspace, #[CurrentUser] User $user, ResetMemory $reset): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $request->validate(['confirm' => ['required', 'accepted']]);

        return ApiResponse::success(['forgotten' => $reset->handle($workspace, $user)], 'Orb has forgotten what it knew about you.');
    }
}
