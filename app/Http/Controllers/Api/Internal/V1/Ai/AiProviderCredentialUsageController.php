<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Ai\AiKeyRemovalResource;
use App\Http\Resources\Ai\AiKeyUsageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiProviderCredential;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Providers\AiKeyRemovalImpact;
use App\Services\Ai\Providers\AiKeyUsage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show what a key was used for lately, and what removing it would do; someone else's personal key is not found. */
final class AiProviderCredentialUsageController extends Controller
{
    /** Show both. */
    public function index(Workspace $workspace, AiProviderCredential $aiProviderCredential, #[CurrentUser] User $user, AiKeyUsage $usage, AiKeyRemovalImpact $impact): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AiCredentialView]);
        abort_unless($aiProviderCredential->isVisibleTo($workspace, $user), 404);

        return ApiResponse::success([
            'usage' => AiKeyUsageResource::make($usage->for($aiProviderCredential)),
            'removal' => AiKeyRemovalResource::make($impact->preview($aiProviderCredential)),
        ]);
    }
}
