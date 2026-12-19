<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\PricingSimulator;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

/** Simulate proposed plan prices and allowances against real usage. */
final readonly class PricingSimulationController
{
    public function __construct(private PricingSimulator $simulator) {}

    /** Simulate it; nothing is changed. */
    public function store(AdminRequest $request): JsonResponse
    {
        $request->validate(['plans' => ['required', 'array', 'min:1'], 'plans.*.plan_id' => ['required', 'uuid', 'exists:plans,id'], 'plans.*.price_monthly' => ['sometimes', 'integer', 'min:0'], 'plans.*.credits_monthly' => ['sometimes', 'integer', 'min:0'], 'days' => ['sometimes', 'integer', 'min:7', 'max:90']]);
        $proposals = [];

        foreach (Cast::rows($request->input('plans')) as $plan) {
            $proposals[Cast::string($plan['plan_id'])] = array_map(Cast::int(...), array_intersect_key($plan, ['price_monthly' => true, 'credits_monthly' => true]));
        }

        return ApiResponse::success($this->simulator->simulate($proposals, $request->integer('days', 30)));
    }
}
