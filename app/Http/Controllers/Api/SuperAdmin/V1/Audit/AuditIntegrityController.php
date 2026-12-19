<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Audit;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Audit\AuditChainVerifier;
use Illuminate\Http\JsonResponse;

/** Check the audit log's chain end to end. */
final readonly class AuditIntegrityController
{
    /** Check it, against an expected head when given. */
    public function index(AdminRequest $request, AuditChainVerifier $verifier): JsonResponse
    {
        return ApiResponse::success($verifier->verify($request->filled('expect_hash') ? $request->string('expect_hash')->toString() : null));
    }
}
