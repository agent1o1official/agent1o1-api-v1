<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Billing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\CreditTransaction;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;

/** List a workspace's credit charges. */
final readonly class CreditTransactionController
{
    /** List them, newest first. */
    public function index(AdminRequest $request, Workspace $workspace): JsonResponse
    {
        $page = CreditTransaction::query()->where('workspace_id', $workspace->id)->latest()->orderByDesc('id')->cursorPaginate($request->perPage(50));

        return ApiResponse::success(['data' => array_values(array_map(fn (CreditTransaction $transaction): array => $transaction->only(['id', 'source_type', 'source_id', 'credits', 'overage_credits', 'debt_credits', 'reason', 'created_at']), $page->items())), 'next_cursor' => $page->nextCursor()?->encode()]);
    }
}
