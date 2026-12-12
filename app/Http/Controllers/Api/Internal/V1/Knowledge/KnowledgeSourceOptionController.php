<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceType;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Credentials\ConnectedAccounts;
use App\Services\Knowledge\Sources\KnowledgeSourceOptions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/** List what an app source can read, for the picker. */
final class KnowledgeSourceOptionController extends Controller
{
    /** List the folders, labels, repositories or channels on the chosen account. */
    public function index(Request $request, Workspace $workspace, #[CurrentUser] User $user, ConnectedAccounts $accounts, KnowledgeSourceOptions $options): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        $request->validate([
            'type' => ['required', Rule::enum(KnowledgeSourceType::class)->except([KnowledgeSourceType::Url])],
            'credential_id' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $type = KnowledgeSourceType::from($request->string('type')->toString());
        $credential = $accounts->pick($workspace, $user, (string) $type->connector(), $request->filled('credential_id') ? $request->string('credential_id')->toString() : null);

        try {
            $found = $options->for($type, $workspace, $user, $credential, $request->string('search')->toString());
        } catch (Throwable $e) {
            report($e);

            return ApiResponse::error('Could not read '.Str::headline($type->value).': '.Str::limit($e->getMessage(), 200).' Try reconnecting it in Apps.', 422);
        }

        return ApiResponse::success(['options' => $found]);
    }
}
