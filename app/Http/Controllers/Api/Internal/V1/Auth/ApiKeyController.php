<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\CreateApiKey;
use App\Actions\Auth\RevokeApiKey;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\StoreApiKeyRequest;
use App\Http\Resources\Auth\ApiKeyResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\ApiKey;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Manage a workspace's public API keys. */
final class ApiKeyController extends Controller
{
    /** List the workspace's keys, newest first. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ApiKeyView]);

        return ApiResponse::success(['api_keys' => ApiKeyResource::collection($workspace->apiKeys()->latest()->get())]);
    }

    /** Create a key; its plain text is shown this once. */
    public function store(StoreApiKeyRequest $request, Workspace $workspace, CreateApiKey $createApiKey): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ApiKeyManage]);

        $newApiKey = $createApiKey->handle(
            $workspace,
            $request->string('name')->toString(),
            $request->abilities(),
            $request->filled('expires_at') ? CarbonImmutable::parse($request->string('expires_at')->toString()) : null,
        );

        return ApiResponse::created([
            'api_key' => ApiKeyResource::make($newApiKey->apiKey),
            'plain_text_key' => $newApiKey->plainTextKey,
        ], 'API key created successfully.');
    }

    /** Revoke a key. */
    public function destroy(Workspace $workspace, ApiKey $apiKey, RevokeApiKey $revokeApiKey): Response
    {
        Gate::authorize('perform', [$workspace, Permission::ApiKeyManage]);

        $revokeApiKey->handle($apiKey);

        return ApiResponse::noContent();
    }
}
