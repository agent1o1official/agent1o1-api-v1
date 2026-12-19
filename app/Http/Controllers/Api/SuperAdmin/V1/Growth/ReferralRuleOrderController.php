<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Actions\Billing\ReorderReferralRules;
use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralRule;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;

/** Put a programme's rules in the order they are checked. */
final readonly class ReferralRuleOrderController
{
    public function __construct(private ReorderReferralRules $reorder, private AdminAudit $audit) {}

    /**
     * Reorder them; every rule of the programme must be listed once.
     *
     * @throws AdminRefused
     */
    public function update(AdminRequest $request, ReferralProgram $program): JsonResponse
    {
        /** @var list<string> $ids */
        $ids = $request->validate(['rule_ids' => ['required', 'list', 'min:1'], 'rule_ids.*' => ['uuid', 'distinct']])['rule_ids'];
        $current = $program->rules()->get(['id'])->map(fn (ReferralRule $rule): string => $rule->id)->sort()->values()->all();

        if ($current !== collect($ids)->sort()->values()->all()) {
            throw new AdminRefused('List every rule of this programme once.', 422);
        }

        $this->reorder->handle($program, $ids);
        $this->audit->record($request->admin(), 'referrals.rules.reordered', $program, null, ['rule_ids' => $ids]);

        return ApiResponse::success($program->rules()->orderBy('sort_order')->get()->toArray());
    }
}
