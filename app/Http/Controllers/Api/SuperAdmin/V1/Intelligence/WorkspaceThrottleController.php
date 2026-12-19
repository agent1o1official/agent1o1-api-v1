<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Intelligence\SpendControls;
use Illuminate\Http\JsonResponse;

/** Pause or resume one workspace's AI use. */
final readonly class WorkspaceThrottleController
{
    public function __construct(private SpendControls $controls) {}

    /** Pause it for some hours. */
    public function store(ReasonRequest $request, Workspace $workspace): JsonResponse
    {
        $request->validate(['hours' => ['required', 'integer', 'min:1', 'max:720']]);
        $this->controls->throttle($request->admin(), $workspace, now()->addHours($request->integer('hours')), $request->reason());

        return ApiResponse::success(null, 'AI use paused for this workspace.');
    }

    /** Resume it. */
    public function destroy(ReasonRequest $request, Workspace $workspace): JsonResponse
    {
        $this->controls->unthrottle($request->admin(), $workspace, $request->reason());

        return ApiResponse::success(null, 'AI use resumed for this workspace.');
    }
}
