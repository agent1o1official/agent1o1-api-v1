<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Actions\Integrations\ConnectAccount;
use App\Actions\Integrations\DisconnectAccount;
use App\Actions\Integrations\UpdateConnectedAccount;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\ConnectAccountRequest;
use App\Http\Requests\Integrations\DisconnectAccountRequest;
use App\Http\Requests\Integrations\UpdateConnectedAccountRequest;
use App\Http\Resources\Integrations\ConnectorCredentialResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Manage the app accounts a workspace connected; someone else's personal account is not found. */
final class ConnectorCredentialController extends Controller
{
    /** List the accounts the user can see. */
    public function index(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ConnectorView]);

        return ApiResponse::success(['connector_credentials' => ConnectorCredentialResource::collection(
            ConnectorCredential::query()->whereBelongsTo($workspace)->visibleTo($user)->with('connector')->orderBy('name')->get(),
        )]);
    }

    /** Show one account. */
    public function show(Workspace $workspace, ConnectorCredential $connectorCredential, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ConnectorView]);
        abort_unless($connectorCredential->isVisibleTo($workspace, $user), 404);

        return ApiResponse::success(['connector_credential' => ConnectorCredentialResource::make($connectorCredential->load('connector'))]);
    }

    /** Connect an account with typed-in keys or a login. */
    public function store(ConnectAccountRequest $request, Workspace $workspace, #[CurrentUser] User $user, ConnectAccount $connectAccount): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ConnectorManage]);

        $credential = $connectAccount->handle(
            $workspace,
            $user,
            Connector::query()->findOrFail($request->string('connector_id')->toString()),
            $request->string('name')->toString(),
            $request->accountData(),
            $request->enum('scope', ConnectorCredentialScope::class) ?? ConnectorCredentialScope::Team,
            $request->boolean('is_default'),
            $request->filled('expires_at') ? $request->date('expires_at')?->toImmutable() : null,
        );

        return ApiResponse::created(['connector_credential' => ConnectorCredentialResource::make($credential->load('connector'))], 'Connector credential created.');
    }

    /** Rename an account, or replace its keys. */
    public function update(UpdateConnectedAccountRequest $request, Workspace $workspace, ConnectorCredential $connectorCredential, #[CurrentUser] User $user, UpdateConnectedAccount $updateConnectedAccount): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ConnectorManage]);
        abort_unless($connectorCredential->isVisibleTo($workspace, $user), 404);

        $data = null;

        if ($request->has('data')) {
            $data = [];

            foreach ($request->array('data') as $key => $value) {
                $data[(string) $key] = $value;
            }
        }

        $credential = $updateConnectedAccount->handle(
            $connectorCredential,
            $request->has('name') ? $request->string('name')->toString() : null,
            $data,
            $request->has('expires_at'),
            $request->filled('expires_at') ? $request->date('expires_at')?->toImmutable() : null,
        );

        return ApiResponse::success(['connector_credential' => ConnectorCredentialResource::make($credential->load('connector'))], 'Connector credential updated.');
    }

    /** Disconnect an account. */
    public function destroy(DisconnectAccountRequest $request, Workspace $workspace, ConnectorCredential $connectorCredential, #[CurrentUser] User $user, DisconnectAccount $disconnectAccount): Response
    {
        Gate::authorize('perform', [$workspace, Permission::ConnectorManage]);
        abort_unless($connectorCredential->isVisibleTo($workspace, $user), 404);

        $replacement = $request->filled('replace_with')
            ? ConnectorCredential::query()->whereBelongsTo($workspace)->visibleTo($user)->findOrFail($request->string('replace_with')->toString())
            : null;

        $disconnectAccount->handle($connectorCredential, $replacement);

        return ApiResponse::noContent();
    }
}
