<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Growth\ReferralStats;
use Illuminate\Http\JsonResponse;

/** Show how referrals do across every programme: who joined, how many went on to use and pay, what was given, and who brought the most. */
final readonly class ReferralStatsController
{
    public function __construct(private ReferralStats $stats) {}

    /** Show them, over the last given days. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['days' => ['nullable', 'integer', 'min:1', 'max:3650']]);
        $days = $request->integer('days', 30);

        return ApiResponse::success($this->stats->get($days));
    }
}
