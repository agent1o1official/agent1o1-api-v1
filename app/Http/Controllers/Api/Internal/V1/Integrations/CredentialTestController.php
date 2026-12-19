<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Actions\Integrations\TestConnectedAccount;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Integrations\ConnectorCredentialResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Check that a connected account still works. */
final class CredentialTestController extends Controller
{
    /** Run the check and return the result with the updated account. */
    public function store(Workspace $workspace, ConnectorCredential $connectorCredential, #[CurrentUser] User $user, TestConnectedAccount $testConnectedAccount): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ConnectorManage]);
        abort_unless($connectorCredential->isVisibleTo($workspace, $user), 404);

        $result = $testConnectedAccount->handle($connectorCredential);

        return ApiResponse::success([
            'result' => [...$result->toArray(), 'tested_at' => $connectorCredential->last_tested_at],
            'connector_credential' => ConnectorCredentialResource::make($connectorCredential->load('connector')),
        ], $result->message);
    }
}
