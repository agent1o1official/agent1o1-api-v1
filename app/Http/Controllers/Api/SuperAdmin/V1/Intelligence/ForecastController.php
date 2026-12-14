<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\Forecasts;
use Illuminate\Http\JsonResponse;

/** Show a forecast: revenue, AI spend, or workspaces about to run out of credits. */
final readonly class ForecastController
{
    public function __construct(private Forecasts $forecasts) {}

    /** Show one. */
    public function show(AdminRequest $request, string $kind): JsonResponse
    {
        $ahead = max(1, min($request->integer('days', 30), 90));

        return ApiResponse::success(match ($kind) {
            'revenue' => $this->forecasts->mrr($ahead),
            'spend' => $this->forecasts->aiSpend($ahead),
            'margin' => $this->forecasts->margin($ahead),
            'accuracy' => $this->forecasts->accuracy(),
            default => $this->forecasts->creditRunOut($ahead),
        });
    }
}
