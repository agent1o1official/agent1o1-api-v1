<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Actions\Ai\CompleteAiProviderConnect;
use App\Actions\Ai\StartAiProviderConnect;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\CompleteAiProviderConnectRequest;
use App\Http\Resources\Ai\AiProviderCredentialResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Connect an AI provider in one click. */
final class AiProviderConnectController extends Controller
{
    /** Start: get the provider's sign-in page. */
    public function store(Workspace $workspace, string $provider, #[CurrentUser] User $user, StartAiProviderConnect $startAiProviderConnect): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AiCredentialView]);

        return ApiResponse::success($startAiProviderConnect->handle($workspace, $user, $provider));
    }

    /** Finish: exchange the code the provider sent back and save the connection. */
    public function update(CompleteAiProviderConnectRequest $request, #[CurrentUser] User $user, CompleteAiProviderConnect $completeAiProviderConnect): JsonResponse
    {
        $credential = $completeAiProviderConnect->handle($user, $request->string('state')->toString(), $request->string('code')->toString());

        return ApiResponse::success(['ai_provider_credential' => AiProviderCredentialResource::make($credential->load('workspace'))], 'AI provider connected.');
    }
}
