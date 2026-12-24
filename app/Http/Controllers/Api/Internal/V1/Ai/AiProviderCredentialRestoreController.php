<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Actions\Ai\RestoreAiProviderKey;
use App\Http\Controllers\Controller;
use App\Http\Resources\Ai\AiProviderCredentialResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiProviderCredential;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Providers\AiKeyPermissions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Bring back a removed AI provider key. */
final class AiProviderCredentialRestoreController extends Controller
{
    /** Restore it; a key that wasn't removed is not found. */
    public function store(Workspace $workspace, AiProviderCredential $aiProviderCredential, #[CurrentUser] User $user, AiKeyPermissions $permissions, RestoreAiProviderKey $restoreAiProviderKey): JsonResponse
    {
        $permissions->authorizeManage($workspace, $aiProviderCredential, $user);
        abort_unless($aiProviderCredential->trashed(), 404);

        return ApiResponse::success(['ai_provider_credential' => AiProviderCredentialResource::make($restoreAiProviderKey->handle($aiProviderCredential))], 'AI provider key restored.');
    }
}
