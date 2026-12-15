<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Exceptions\Billing\ReferralRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralCode;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Billing\Referrals\ReferralCodes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** Members' referral codes: find one, change its words, or switch it off. */
final readonly class ReferralCodeController
{
    public function __construct(private ReferralCodes $codes, private AdminAudit $audit) {}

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
    public function update(ReasonRequest $request, ReferralCode $code): JsonResponse
    {
        $request->validate(['code' => ['sometimes', 'string', 'regex:'.ReferralCodes::PATTERN], 'is_active' => ['sometimes', 'boolean:strict']]);
        $original = $code->getAttributes();

        if ($request->filled('code')) {
            $this->codes->rename($code, $request->string('code')->toString());
        }

        if ($request->has('is_active')) {
            $code->update(['is_active' => $request->boolean('is_active')]);
        }

        $this->audit->record($request->admin(), 'referrals.code.updated', $code, array_intersect_key($original, ['code' => true, 'is_active' => true]), $code->only(['code', 'is_active']), $request->reason());

        return ApiResponse::success($code->load('user:id,name,email')->toArray());
    }
}
