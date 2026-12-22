<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\ReferralProgram;
use App\Services\Admin\Growth\ReferralAdmin;
use Illuminate\Http\JsonResponse;

/** Put a programme's rules in the order they are checked. */
final readonly class ReferralRuleOrderController
{
    public function __construct(private ReferralAdmin $admin) {}

    /**
     * Reorder them; every rule of the programme must be listed once.
     *
     * @throws AdminRefused
     */
    public function update(AdminRequest $request, ReferralProgram $program): JsonResponse
    {
        /** @var list<string> $ids */
        $ids = $request->validate(['rule_ids' => ['required', 'list', 'min:1'], 'rule_ids.*' => ['uuid', 'distinct']])['rule_ids'];
        $this->admin->reorderRules($request->admin(), $program, $ids);

        return ApiResponse::success($program->rules()->orderBy('sort_order')->get()->toArray());
    }
}
