<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\ApiKeyResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\ApiKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tell an API key's caller which key and workspace they are using. */
final class MeController extends Controller
{
    /** Show the key and its workspace. */
    public function show(Request $request): JsonResponse
    {
        $apiKey = $request->attributes->get('api_key');

        abort_unless($apiKey instanceof ApiKey, 401);

        return ApiResponse::success([
            'api_key' => ApiKeyResource::make($apiKey),
            'workspace' => ['id' => $apiKey->workspace->id, 'name' => $apiKey->workspace->name, 'slug' => $apiKey->workspace->slug],
        ]);
    }
}
