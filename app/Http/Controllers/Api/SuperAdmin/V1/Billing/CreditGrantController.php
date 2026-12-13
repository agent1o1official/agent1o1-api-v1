<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Billing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\GrantCreditsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\CreditGrant;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Billing\BillingExceptions;
use Illuminate\Http\JsonResponse;

/** List, give and take back a workspace's credits. */
final readonly class CreditGrantController
{
    public function __construct(private BillingExceptions $billing) {}

    /** List the workspace's grants, newest first. */
    public function index(AdminRequest $request, Workspace $workspace): JsonResponse
    {
        return ApiResponse::success(array_values(CreditGrant::query()->where('workspace_id', $workspace->id)->latest()->limit(100)->get()
            ->map(fn (CreditGrant $grant): array => [...$grant->only(['id', 'amount', 'remaining', 'payment_reference', 'granted_by', 'reason', 'revoke_reason']), 'source' => $grant->source->value, 'starts_at' => $grant->starts_at, 'expires_at' => $grant->expires_at, 'revoked_at' => $grant->revoked_at, 'created_at' => $grant->created_at])->all()));
    }

    /** Give credits. */
    public function store(GrantCreditsRequest $request, Workspace $workspace): JsonResponse
    {
        $grant = $this->billing->grantCredits($request->admin(), $workspace, $request->integer('credits'), $request->reason(), $request->date('expires_at'));

        return ApiResponse::created(['credit_grant_id' => $grant->id, 'credits' => $request->integer('credits')], 'Credits granted.');
    }
}
