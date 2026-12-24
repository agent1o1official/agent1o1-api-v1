<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\Models\Discovery\IgnoreProviderModelsRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Discovery\ProviderModelIgnorer;
use Illuminate\Http\JsonResponse;

class DiscoveryModelUnignoreController
{
    public function store(IgnoreProviderModelsRequest $request, ProviderModelIgnorer $ignorer): JsonResponse
    {
        $count = $ignorer->unignore($request->admin(), $request->selection(), $request->string('reason')->toString());

        return ApiResponse::success(['count' => $count], "{$count} model(s) brought back.");
    }
}
