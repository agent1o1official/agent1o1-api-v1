<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Runs;

use App\Actions\Runs\CancelRun;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Resources\Runs\PublicRunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\Run;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Stop a run over the public API. */
final class RunCancellationController extends PublicController
{
    /** Cancel it and everything it belongs to. */
    public function store(Request $request, Run $run, CancelRun $cancel): JsonResponse
    {
        abort_if($run->workspace_id !== $this->workspace($request)->id, 404);

        return ApiResponse::success(['run' => PublicRunResource::make($cancel->handle($run)->load('nodeRuns.creditTransaction'))], 'Run cancelled.');
    }
}
