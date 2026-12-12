<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Contracts\Ai\AiProviderConnector;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelRoute;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Connect\AiProviderConnectors;
use App\Services\Ai\Providers\AiKeyPermissions;
use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List the AI providers a workspace can add its own keys for, with the models each key would run. */
final class AiProviderController extends Controller
{
    /** List them, featured first, then in the admin's or config's order. */
    public function index(Workspace $workspace, #[CurrentUser] User $user, AiProviderSettings $settings, AiProviderConnectors $connectors, AiKeyPermissions $permissions): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AiCredentialView]);

        $enabled = $settings->enabledProviders();
        $models = [];

        foreach (ModelRoute::query()->with('modelCatalog')->where('is_enabled', true)->whereIn('execution_provider', $enabled)
            ->whereHas('modelCatalog', fn (Builder $query): Builder => $query->where('is_active', true)->where('is_internal', false))->get() as $route) {
            $models[$route->execution_provider][$route->modelCatalog->id] = [$route->modelCatalog->sort_order, $route->modelCatalog->display_name];
        }

        $order = array_flip($enabled);
        $providers = [];

        foreach ($enabled as $key) {
            $names = $models[$key] ?? [];
            uasort($names, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $connector = $connectors->enabled($key);
            $guide = config("byok.providers.{$key}.key_guide");

            $providers[] = [
                'key' => $key,
                'label' => $settings->label($key),
                'key_url' => config("byok.providers.{$key}.key_url"),
                'key_placeholder' => config("byok.providers.{$key}.key_placeholder") ?: null,
                'key_prefix' => config("byok.providers.{$key}.key_prefix") ?: null,
                'key_guide' => is_array($guide) ? $guide : [],
                'models' => array_column($names, 1),
                'covers_knowledge_base' => $key === config('ai.default_for_embeddings'),
                'free_tier' => $settings->freeTierNote($key),
                'featured' => $settings->featured($key),
                'connect' => $connector instanceof AiProviderConnector ? ['label' => $connector->label()] : null,
            ];
        }

        usort($providers, fn (array $a, array $b): int => [$a['featured'] ? 0 : 1, $settings->sortOrder($a['key']) ?? PHP_INT_MAX, $order[$a['key']]]
            <=> [$b['featured'] ? 0 : 1, $settings->sortOrder($b['key']) ?? PHP_INT_MAX, $order[$b['key']]]);

        return ApiResponse::success([
            'providers' => $providers,
            'can_add_team' => $permissions->mayManage($workspace, $user, ConnectorCredentialScope::Team),
            'can_add_personal' => $permissions->mayManage($workspace, $user, ConnectorCredentialScope::Personal),
        ]);
    }
}
