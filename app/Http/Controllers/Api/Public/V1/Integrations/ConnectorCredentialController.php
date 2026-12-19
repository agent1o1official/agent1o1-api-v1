<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Integrations;

use App\Actions\Integrations\ConnectAccount;
use App\Actions\Integrations\DisconnectAccount;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Requests\Integrations\ConnectAccountRequest;
use App\Http\Resources\Integrations\PublicConnectorCredentialResource;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Add, list and remove the team's app accounts over the public API; a member's personal account is not found, and OAuth apps connect in the app. */
final class ConnectorCredentialController extends PublicController
{
    /** List them by name. */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(['connector_credentials' => PublicConnectorCredentialResource::collection(ConnectorCredential::query()->where('workspace_id', $this->workspace($request)->id)->where('scope', ConnectorCredentialScope::Team)->with('connector')->orderBy('name')->get())]);
    }

    /** Show one. */
    public function show(Request $request, ConnectorCredential $connectorCredential): JsonResponse
    {
        $this->authorizeCredential($request, $connectorCredential);

        return ApiResponse::success(['connector_credential' => PublicConnectorCredentialResource::make($connectorCredential->load('connector'))]);
    }

    /** Add one with typed-in keys, for the whole team. */
    public function store(ConnectAccountRequest $request, ConnectAccount $connect): JsonResponse
    {
        $credential = $connect->handle($this->workspace($request), null, Connector::query()->findOrFail($request->string('connector_id')->toString()), $request->string('name')->toString(), $request->accountData(), ConnectorCredentialScope::Team);

        return ApiResponse::created(['connector_credential' => PublicConnectorCredentialResource::make($credential->load('connector'))], 'Connector credential created.');
    }

    /** Remove one. */
    public function destroy(Request $request, ConnectorCredential $connectorCredential, DisconnectAccount $disconnect): Response
    {
        $this->authorizeCredential($request, $connectorCredential);
        $disconnect->handle($connectorCredential);

        return ApiResponse::noContent();
    }

    /** Check it is one of the workspace's team accounts. */
    private function authorizeCredential(Request $request, ConnectorCredential $credential): void
    {
        abort_if($credential->workspace_id !== $this->workspace($request)->id || $credential->scope !== ConnectorCredentialScope::Team, 404);
    }
}
