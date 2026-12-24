<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Actions\Ai\DeleteAiProviderKey;
use App\Actions\Ai\StoreAiProviderKey;
use App\Actions\Ai\UpdateAiProviderKey;
use App\Data\Ai\ConnectedAiCredential;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\StoreAiProviderKeyRequest;
use App\Http\Requests\Ai\UpdateAiProviderKeyRequest;
use App\Http\Resources\Ai\AiProviderCredentialResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiProviderCredential;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Providers\AiKeyPermissions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Manage a workspace's own AI provider keys.
 *
 * Team keys need key management; personal keys need the personal-key permission and the policy to allow them.
 * Someone else's personal key is not found.
 */
final class AiProviderCredentialController extends Controller
{
    /** List the keys the user can see. */
    public function index(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AiCredentialView]);

        return ApiResponse::success(['ai_provider_credentials' => AiProviderCredentialResource::collection(
            AiProviderCredential::query()->whereBelongsTo($workspace)->visibleTo($user)->with('workspace')->orderBy('execution_provider')->orderBy('created_at')->get(),
        )]);
    }

    /** Add a pasted key, checked with the provider first. */
    public function store(StoreAiProviderKeyRequest $request, Workspace $workspace, #[CurrentUser] User $user, AiKeyPermissions $permissions, StoreAiProviderKey $storeAiProviderKey): JsonResponse
    {
        $scope = $request->enum('scope', ConnectorCredentialScope::class) ?? ConnectorCredentialScope::Team;
        Gate::authorize('perform', [$workspace, $scope === ConnectorCredentialScope::Personal ? Permission::AiCredentialUsePersonal : Permission::AiCredentialManage]);

        $stored = $storeAiProviderKey->handle(
            $workspace,
            $user,
            $request->string('execution_provider')->toString(),
            $scope,
            ConnectedAiCredential::pasted($request->string('api_key')->toString()),
            $request->filled('name') ? $request->string('name')->toString() : null,
            $request->boolean('is_default'),
        );

        return ApiResponse::created(['ai_provider_credential' => AiProviderCredentialResource::make($stored['credential']->load('workspace'))], $stored['message']);
    }

    /** Rename a key, or replace it. */
    public function update(UpdateAiProviderKeyRequest $request, Workspace $workspace, AiProviderCredential $aiProviderCredential, #[CurrentUser] User $user, AiKeyPermissions $permissions, UpdateAiProviderKey $updateAiProviderKey): JsonResponse
    {
        $permissions->authorizeManage($workspace, $aiProviderCredential, $user);

        $credential = $updateAiProviderKey->handle(
            $aiProviderCredential,
            $request->has('name') ? $request->string('name')->toString() : null,
            $request->has('api_key') ? $request->string('api_key')->toString() : null,
        );

        return ApiResponse::success(['ai_provider_credential' => AiProviderCredentialResource::make($credential)], 'AI provider key updated.');
    }

    /** Remove a key; it can be restored. */
    public function destroy(Workspace $workspace, AiProviderCredential $aiProviderCredential, #[CurrentUser] User $user, AiKeyPermissions $permissions, DeleteAiProviderKey $deleteAiProviderKey): Response
    {
        $permissions->authorizeManage($workspace, $aiProviderCredential, $user);

        $deleteAiProviderKey->handle($aiProviderCredential);

        return ApiResponse::noContent();
    }
}
