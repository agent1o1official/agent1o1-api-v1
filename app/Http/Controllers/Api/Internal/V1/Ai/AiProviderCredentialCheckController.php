<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Actions\Ai\CheckAiProviderKey;
use App\Http\Controllers\Controller;
use App\Http\Resources\Ai\AiProviderCredentialResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiProviderCredential;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Providers\AiKeyPermissions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Check a stored AI provider key again now. */
final class AiProviderCredentialCheckController extends Controller
{
    /** Run the check and return the result with the updated key. */
    public function store(Workspace $workspace, AiProviderCredential $aiProviderCredential, #[CurrentUser] User $user, AiKeyPermissions $permissions, CheckAiProviderKey $checkAiProviderKey): JsonResponse
    {
        $permissions->authorizeManage($workspace, $aiProviderCredential, $user);

        $result = $checkAiProviderKey->handle($aiProviderCredential);

        return ApiResponse::success([
            'result' => ['ok' => $result->ok, 'message' => $result->message],
            'ai_provider_credential' => AiProviderCredentialResource::make($aiProviderCredential),
        ], $result->message);
    }
}
