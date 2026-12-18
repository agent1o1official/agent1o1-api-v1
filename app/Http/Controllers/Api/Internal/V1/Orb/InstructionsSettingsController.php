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

/** The instructions a member wants Orb to follow in every chat. */
final class InstructionsSettingsController extends Controller
{
    /** Show them. */
    public function show(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        return ApiResponse::success(['custom_instructions' => OrbSettings::for($workspace->id, $user->id)->custom_instructions]);
    }

    /** Replace them; empty clears them. */
    public function update(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $request->validate(['custom_instructions' => ['present', 'nullable', 'string', 'max:4000']]);

        $settings = OrbSettings::for($workspace->id, $user->id);
        $instructions = trim($request->string('custom_instructions')->toString());
        $settings->fill(['custom_instructions' => $instructions === '' ? null : $instructions])->save();

        return ApiResponse::success(['custom_instructions' => $settings->custom_instructions], 'Saved.');
    }
}
