<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Knowledge\KnowledgeSourceType;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Credentials\ConnectedAccounts;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List the apps knowledge can sync from, with the member's accounts for each. */
final class KnowledgeSourceAppController extends Controller
{
    /** List each app, its working accounts, and whether one needs reconnecting. */
    public function index(Workspace $workspace, #[CurrentUser] User $user, ConnectedAccounts $accounts): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        $apps = [];

        foreach (KnowledgeSourceType::cases() as $type) {
            $connector = $type->connector();

            if ($connector === null) {
                continue;
            }

            $apps[] = [
                'type' => $type->value,
                'accounts' => $accounts->usable($workspace, $user, $connector)->map(fn (ConnectorCredential $credential): array => ['id' => $credential->id, 'name' => $credential->name, 'shared' => $credential->scope === ConnectorCredentialScope::Team])->values(),
                'expired' => $accounts->hasExpired($workspace, $user, $connector),
            ];
        }

        return ApiResponse::success(['apps' => $apps]);
    }
}
