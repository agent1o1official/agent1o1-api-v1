<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Intelligence\RoutingSimulator;
use Illuminate\Http\JsonResponse;

/** Simulate moving one model's traffic to another. */
final readonly class RoutingSimulationController
{
    public function __construct(private RoutingSimulator $simulator) {}

    /** Simulate it; nothing is changed. */
    public function store(AdminRequest $request): JsonResponse
    {
        $request->validate(['from_provider' => ['required', 'string', 'max:60'], 'from_model' => ['required', 'string', 'max:120'], 'to_provider' => ['required', 'string', 'max:60'], 'to_model' => ['required', 'string', 'max:120'], 'feature' => ['nullable', 'string', 'max:64'], 'days' => ['sometimes', 'integer', 'min:1', 'max:90']]);

        return ApiResponse::success($this->simulator->simulate($request->string('from_provider')->toString(), $request->string('from_model')->toString(), $request->string('to_provider')->toString(), $request->string('to_model')->toString(), $request->filled('feature') ? $request->string('feature')->toString() : null, $request->integer('days', 30)));
    }
}
