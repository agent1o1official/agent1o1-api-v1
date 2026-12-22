<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReferralBlockedDomainRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralBlockedDomain;
use App\Services\Admin\Growth\ReferralAdmin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** The email domains whose sign-ups never count as referrals. */
final readonly class ReferralBlockedDomainController
{
    public function __construct(private ReferralAdmin $admin) {}

    /** List them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(['domains' => ReferralBlockedDomain::query()->orderBy('domain')->get(['id', 'domain', 'reason', 'created_at'])->toArray()]);
    }

    /** Block one. */
    public function store(ReferralBlockedDomainRequest $request): JsonResponse
    {
        $domain = $this->admin->blockDomain($request->admin(), $request->string('domain')->toString(), $request->filled('reason') ? $request->string('reason')->toString() : null);

        return ApiResponse::created($domain->only(['id', 'domain', 'reason', 'created_at']));
    }

    /** Let one count again. */
    public function destroy(AdminRequest $request, ReferralBlockedDomain $domain): Response
    {
        $this->admin->unblockDomain($request->admin(), $domain);

        return ApiResponse::noContent();
    }
}
