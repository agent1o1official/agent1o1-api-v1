<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Exceptions\Billing\ReferralRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReferralCodeRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralCode;
use App\Services\Admin\Growth\ReferralAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** Members' referral codes: find one, change its words, switch it off, or set it up for a partner deal: its own programme, a reward multiplier, a use limit and an end date. */
final readonly class ReferralCodeController
{
    public function __construct(private ReferralAdmin $admin) {}

    /** List them, most opened first, by code or person when searching. */
    public function index(AdminRequest $request): JsonResponse
    {
        $search = '%'.addcslashes($request->string('search')->trim()->toString(), '\\%_').'%';
        $page = ReferralCode::query()->with('user:id,name,email')
            ->when($search !== '%%', fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->whereLike('code', $search)->orWhereHas('user', fn (Builder $users): Builder => $users->whereLike('email', $search)->orWhereLike('name', $search))))
            ->orderByDesc('visits')->latest()->paginate($request->perPage(50));

        return ApiResponse::success(['data' => $page->items(), 'total' => $page->total()]);
    }

    /**
     * Change one; links with the old words, or of a code switched off, stop working.
     *
     * @throws ReferralRefused
     */
    public function update(ReferralCodeRequest $request, ReferralCode $code): JsonResponse
    {
        /** @var array<string, mixed> $changes */
        $changes = $request->only(['is_active', 'program_id', 'max_uses', 'expires_at', 'rule_multiplier']);
        $this->admin->updateCode($request->admin(), $code, $request->filled('code') ? $request->string('code')->toString() : null, $changes, $request->reason());

        return ApiResponse::success($code->load('user:id,name,email')->toArray());
    }
}
