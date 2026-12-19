<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\CreditPackResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show the credit packs a workspace bought. */
final class PurchasedCreditPackController extends Controller
{
    /** List the purchases, pending, active and refunded, newest first. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        return ApiResponse::success(['credit_packs' => CreditPackResource::collection($workspace->creditPacks()->latest()->get())]);
    }
}
