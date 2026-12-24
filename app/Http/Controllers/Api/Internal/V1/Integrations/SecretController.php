<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Actions\Integrations\DeleteSecret;
use App\Actions\Integrations\SaveSecret;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\SaveSecretRequest;
use App\Http\Resources\Integrations\SecretResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Integrations\Secret;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Manage a workspace's secrets and variables. */
final class SecretController extends Controller
{
    /** List them by key. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::SecretView]);

        return ApiResponse::success(['secrets' => SecretResource::collection(Secret::query()->whereBelongsTo($workspace)->orderBy('key')->get())]);
    }

    /** Show one. */
    public function show(Workspace $workspace, Secret $secret): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::SecretView]);
        abort_unless($secret->workspace_id === $workspace->id, 404);

        return ApiResponse::success(['secret' => SecretResource::make($secret)]);
    }

    /** Add one. */
    public function store(SaveSecretRequest $request, Workspace $workspace, #[CurrentUser] User $user, SaveSecret $saveSecret): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::SecretManage]);

        return ApiResponse::created(['secret' => SecretResource::make($saveSecret->handle($workspace, $user, $request->fields()))], 'Secret created.');
    }

    /** Change one. */
    public function update(SaveSecretRequest $request, Workspace $workspace, Secret $secret, #[CurrentUser] User $user, SaveSecret $saveSecret): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::SecretManage]);
        abort_unless($secret->workspace_id === $workspace->id, 404);

        return ApiResponse::success(['secret' => SecretResource::make($saveSecret->handle($workspace, $user, $request->fields(), $secret))], 'Secret updated.');
    }

    /** Delete one. */
    public function destroy(Workspace $workspace, Secret $secret, DeleteSecret $deleteSecret): Response
    {
        Gate::authorize('perform', [$workspace, Permission::SecretManage]);
        abort_unless($secret->workspace_id === $workspace->id, 404);

        $deleteSecret->handle($workspace, $secret);

        return ApiResponse::noContent();
    }
}
