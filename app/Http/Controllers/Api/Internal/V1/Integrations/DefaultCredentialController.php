<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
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

/** Choose the account steps use for an app when they name none. */
final class DefaultCredentialController extends Controller
{
    /** Make the account its app's default. */
    public function store(Workspace $workspace, ConnectorCredential $connectorCredential, #[CurrentUser] User $user, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ConnectorManage]);
        abort_unless($connectorCredential->isVisibleTo($workspace, $user), 404);

        $connectorCredential->markAsDefault();
        $recordAuditEvent->handle($workspace, AuditAction::ConnectorCredentialDefaultChanged, $connectorCredential);

        return ApiResponse::success(['connector_credential' => ConnectorCredentialResource::make($connectorCredential->load('connector'))], 'Default connector credential set.');
    }
}
