<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Billing;

use App\Http\Requests\Admin\GrantCreditsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Billing\BillingExceptions;
use Illuminate\Http\JsonResponse;

/** Take credits back from a workspace. */
final readonly class CreditRevokeController
{
    public function __construct(private BillingExceptions $billing) {}

    /** Take them back. */
    public function store(GrantCreditsRequest $request, Workspace $workspace): JsonResponse
    {
        return ApiResponse::success(['recovered' => $this->billing->revokeCredits($request->admin(), $workspace, $request->integer('credits'), $request->reason())], 'Credits taken back.');
    }
}
