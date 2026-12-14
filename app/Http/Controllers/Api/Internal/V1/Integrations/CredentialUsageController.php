<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Enums\Workspaces\Permission;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Credentials\CredentialUsage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show what would break if a connected account went away. */
final class CredentialUsageController
{
    /** Show it. */
    public function index(Workspace $workspace, ConnectorCredential $connectorCredential, #[CurrentUser] User $user, CredentialUsage $usage): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ConnectorView]);
        abort_unless($connectorCredential->isVisibleTo($workspace, $user), 404);

        return ApiResponse::success(['usage' => $usage->for($connectorCredential)]);
    }
}
