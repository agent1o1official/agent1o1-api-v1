<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Runs;

use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Resources\Runs\PublicNodeRunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Show a run's steps over the public API, so a caller can see which one failed. */
final class NodeRunController extends PublicController
{
    /** List them in the order they ran. */
    public function index(Request $request, Run $run): JsonResponse
    {
        abort_if($run->workspace_id !== $this->workspace($request)->id, 404);

        return ApiResponse::success(['node_runs' => PublicNodeRunResource::collection($run->nodeRuns()->with('creditTransaction')->oldest()->oldest('id')->get())]);
    }

    /** Show one. */
    public function show(Request $request, Run $run, NodeRun $nodeRun): JsonResponse
    {
        abort_if($run->workspace_id !== $this->workspace($request)->id || $nodeRun->run_id !== $run->id, 404);

        return ApiResponse::success(['node_run' => PublicNodeRunResource::make($nodeRun->load('creditTransaction'))]);
    }
}
