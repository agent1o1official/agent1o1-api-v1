<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Actions\Integrations\CompleteOAuthConnection;
use App\Actions\Integrations\StartOAuthConnection;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\CompleteOAuthConnectionRequest;
use App\Http\Requests\Integrations\StartOAuthConnectionRequest;
use App\Http\Resources\Integrations\ConnectorCredentialResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Connect app accounts through OAuth. */
final class OAuthConnectionController extends Controller
{
    /** Start: get the app's sign-in page, optionally to reconnect an account. */
    public function store(StartOAuthConnectionRequest $request, Workspace $workspace, #[CurrentUser] User $user, StartOAuthConnection $startOAuthConnection): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ConnectorManage]);

        $connector = Connector::query()->findOrFail($request->string('connector_id')->toString());

        $reconnecting = $request->filled('connector_credential_id')
            ? ConnectorCredential::query()->whereBelongsTo($workspace)->whereBelongsTo($connector)->visibleTo($user)->findOrFail($request->string('connector_credential_id')->toString())
            : null;

        return ApiResponse::success($startOAuthConnection->handle(
            $workspace,
            $user,
            $connector,
            $request->string('name')->toString(),
            $request->string('redirect_uri')->toString(),
            $request->enum('scope', ConnectorCredentialScope::class) ?? ConnectorCredentialScope::Team,
            $reconnecting instanceof ConnectorCredential ? $reconnecting : null,
        ));
    }

    /** Finish: exchange the code the app sent back and save the account. */
    public function update(CompleteOAuthConnectionRequest $request, #[CurrentUser] User $user, CompleteOAuthConnection $completeOAuthConnection): JsonResponse
    {
        $credential = $completeOAuthConnection->handle($user, $request->string('state')->toString(), $request->string('code')->toString());

        return ApiResponse::success(['connector_credential' => ConnectorCredentialResource::make($credential->load('connector'))], 'App connected.');
    }
}
