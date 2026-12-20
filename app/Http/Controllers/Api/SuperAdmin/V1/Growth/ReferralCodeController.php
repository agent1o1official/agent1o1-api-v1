<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Exceptions\Billing\ReferralRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralCode;
use App\Models\Billing\ReferralProgram;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Billing\Referrals\ReferralCodes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** Members' referral codes: find one, change its words, switch it off, or set it up for a partner deal: its own programme, a reward multiplier, a use limit and an end date. */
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
        $request->validate([
            'code' => ['sometimes', 'string', 'regex:'.ReferralCodes::PATTERN],
            'is_active' => ['sometimes', 'boolean:strict'],
            'program_id' => ['sometimes', 'nullable', 'uuid', Rule::exists((new ReferralProgram)->getTable(), 'id')],
            'max_uses' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'rule_multiplier' => ['sometimes', 'numeric', 'min:0', 'max:100'],
        ]);
        $original = $code->getAttributes();
        $fields = ['code' => true, 'is_active' => true, 'program_id' => true, 'max_uses' => true, 'expires_at' => true, 'rule_multiplier' => true];

        if ($request->filled('code')) {
            $this->codes->rename($code, $request->string('code')->toString());
        }

        /** @var array<string, mixed> $changes */
        $changes = $request->only(['is_active', 'program_id', 'max_uses', 'expires_at', 'rule_multiplier']);
        $code->update($changes);

        $this->audit->record($request->admin(), 'referrals.code.updated', $code, array_intersect_key($original, $fields), array_intersect_key($code->getAttributes(), $fields), $request->reason());

        return ApiResponse::success($code->load('user:id,name,email')->toArray());
    }
}
