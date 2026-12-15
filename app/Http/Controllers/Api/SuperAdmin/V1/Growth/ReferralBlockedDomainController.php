<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralBlockedDomain;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** The email domains whose sign-ups never count as referrals. */
final readonly class ReferralBlockedDomainController
{
    public function __construct(private AdminAudit $audit) {}

    /** List them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(['domains' => ReferralBlockedDomain::query()->orderBy('domain')->get(['id', 'domain', 'reason', 'created_at'])->toArray()]);
    }

    /** Block one. */
    public function store(AdminRequest $request): JsonResponse
    {
        $request->merge(['domain' => Str::lower(Str::after($request->string('domain')->trim()->toString(), '@'))]);
        $request->validate(['domain' => ['required', 'string', 'max:253', 'regex:/^([a-z0-9-]+\.)+[a-z]{2,}$/', 'unique:referral_blocked_domains,domain'], 'reason' => ['nullable', 'string', 'max:250']]);

        $domain = ReferralBlockedDomain::query()->create(['domain' => $request->string('domain')->toString(), 'reason' => $request->filled('reason') ? $request->string('reason')->toString() : null]);
        $this->audit->record($request->admin(), 'referrals.domain.blocked', $domain, null, $domain->only(['domain', 'reason']));

        return ApiResponse::created($domain->only(['id', 'domain', 'reason', 'created_at']));
    }

    /** Let one count again. */
    public function destroy(AdminRequest $request, ReferralBlockedDomain $domain): Response
    {
        $this->audit->record($request->admin(), 'referrals.domain.unblocked', $domain, $domain->only(['domain']));
        $domain->delete();

        return ApiResponse::noContent();
    }
}
