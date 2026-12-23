<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\CreditTransactionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\CreditTransaction;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Show what a workspace's credits were spent on. */
final class CreditController extends Controller
{
    /** List the charges, newest first: for one kind of work, or over the last days, when asked. */
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);
        $request->validate([
            'source_type' => ['sometimes', 'string', 'max:100'],
            'days' => ['sometimes', 'integer', 'min:1', 'max:365'],
        ]);

        $transactions = CreditTransaction::query()
            ->with('allocations.grant')
            ->where('workspace_id', $workspace->id)
            ->when($request->filled('source_type'), fn (Builder $query): Builder => $query->where('source_type', $request->string('source_type')->toString()))
            ->when($request->filled('days'), fn (Builder $query): Builder => $query->where('created_at', '>=', now()->subDays($request->integer('days') - 1)->startOfDay()))
            ->latest()
            ->paginate(min(max($request->integer('per_page', 25), 1), 100));

        return ApiResponse::paginated(CreditTransactionResource::collection($transactions));
    }
}
