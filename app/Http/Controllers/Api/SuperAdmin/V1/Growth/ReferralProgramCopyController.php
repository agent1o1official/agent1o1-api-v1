<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralRule;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/** Copy a referral programme with its rules, switched off, to change and start later. */
final readonly class ReferralProgramCopyController
{
    public function __construct(private AdminAudit $audit) {}

    /** Copy it. */
    public function store(AdminRequest $request, ReferralProgram $program): JsonResponse
    {
        $copy = $program->replicate()->fill(['name' => Str::limit($program->name, 110, '').' (copy)', 'is_active' => false, 'is_default' => false]);
        $copy->save();
        $program->rules()->get()->each(fn (ReferralRule $rule): bool => $rule->replicate()->fill(['program_id' => $copy->id])->save());
        $this->audit->record($request->admin(), 'referrals.program.copied', $copy, null, ['from' => $program->id, 'name' => $copy->name]);

        return ApiResponse::created($copy->load('rules.plan')->toArray());
    }
}
