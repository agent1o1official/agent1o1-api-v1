<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\ModelAdmin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Pause routing to a provider during an outage, and resume it. */
final readonly class AiProviderPauseController
{
    public function __construct(private ModelAdmin $models) {}

    /** Pause it. */
    public function store(ReasonRequest $request, string $provider): JsonResponse
    {
        return ApiResponse::created($this->models->pause($request->admin(), $provider, $request->reason())->toArray(), 'Provider paused.');
    }

    /** Resume it. */
    public function destroy(ReasonRequest $request, string $provider): Response
    {
        $this->models->resume($request->admin(), $provider, $request->reason());

        return ApiResponse::noContent();
    }
}
