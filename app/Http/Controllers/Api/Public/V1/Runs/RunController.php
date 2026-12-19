<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Runs;

use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Requests\Runs\IndexRunsRequest;
use App\Http\Resources\Runs\PublicRunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\Run;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** List and show the workspace's runs over the public API. */
final class RunController extends PublicController
{
    /** List them, newest first, by status or workflow when asked. */
    public function index(IndexRunsRequest $request): JsonResponse
    {
        $runs = Run::query()
            ->where('workspace_id', $this->workspace($request)->id)
            ->when($request->string('status')->toString(), fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when($request->string('workflow_id')->toString(), fn (Builder $query, string $workflowId): Builder => $query->where('workflow_id', $workflowId))
            ->with('nodeRuns.creditTransaction')
            ->latest()
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return ApiResponse::paginated(PublicRunResource::collection($runs));
    }

    /** Show one. */
    public function show(Request $request, Run $run): JsonResponse
    {
        abort_if($run->workspace_id !== $this->workspace($request)->id, 404);

        return ApiResponse::success(['run' => PublicRunResource::make($run->load('nodeRuns.creditTransaction'))]);
    }
}
