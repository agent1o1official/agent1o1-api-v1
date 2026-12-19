<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Workflows;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\Engine\WorkflowRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Take the one-time callback a Wait step is waiting for; the token in the URL is the whole of the auth. */
final class WaitCallbackController extends Controller
{
    /** Settle the waiting step with what was sent. */
    public function __invoke(string $token, Request $request, WorkflowRunner $runner): JsonResponse
    {
        $nodeRun = $runner->resolveCallback($token, Cast::array($request->all()));

        return ApiResponse::success(['node_run_id' => $nodeRun->id], 'Callback accepted.');
    }
}
