<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\OpenBillingPortal;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Open the gateway's billing portal. */
final class BillingPortalController extends Controller
{
    /** Get a one-time link to the portal. */
    public function store(Workspace $workspace, OpenBillingPortal $openBillingPortal): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        return ApiResponse::success(['url' => $openBillingPortal->handle($workspace)]);
    }
}
