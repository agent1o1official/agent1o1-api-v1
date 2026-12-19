<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Enums\Ai\PriceEnforcement;
use App\Enums\Billing\SpendKillSwitch;
use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\SpendControls;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** Show and change the platform spend guard rails. */
final readonly class SpendControlController
{
    public function __construct(private SpendControls $controls) {}

    /** Show them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success($this->controls->show());
    }

    /** Change them. */
    public function update(StepUpRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $values */
        $values = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'kill_switch' => ['sometimes', Rule::enum(SpendKillSwitch::class)],
            'free_tier_daily_budget_usd' => ['sometimes', 'numeric', 'min:0'],
            'platform_daily_budget_usd' => ['sometimes', 'numeric', 'min:0'],
            'platform_hard_stop_ratio' => ['sometimes', 'numeric', 'min:1', 'max:10'],
            'price_enforcement' => ['sometimes', Rule::enum(PriceEnforcement::class)],
            'unpriced_fallback_mode' => ['sometimes', Rule::in(['tier_max', 'flat'])],
        ]);
        $this->controls->update($request->admin(), array_diff_key($values, ['reason' => true, 'totp_code' => true]), $request->reason());

        return ApiResponse::success($this->controls->show());
    }
}
