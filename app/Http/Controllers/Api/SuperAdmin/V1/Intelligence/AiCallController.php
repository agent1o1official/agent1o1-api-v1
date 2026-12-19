<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiCallEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** Show recent AI calls across the platform, and every step of one trace. */
final readonly class AiCallController
{
    /** List the latest, by status, provider, workspace or feature. */
    public function index(AdminRequest $request): JsonResponse
    {
        $calls = AiCallEvent::query()
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('provider'), fn (Builder $query): Builder => $query->where('provider', $request->string('provider')->toString()))
            ->when($request->filled('workspace_id'), fn (Builder $query): Builder => $query->where('workspace_id', $request->string('workspace_id')->toString()))
            ->when($request->filled('feature'), fn (Builder $query): Builder => $query->where('feature', $request->string('feature')->toString()))
            ->latest('occurred_at')->limit(max(1, min($request->integer('limit', 100), 500)))->get();

        return ApiResponse::success($calls->toArray());
    }

    /** Show one trace's steps in order. */
    public function show(string $traceId): JsonResponse
    {
        return ApiResponse::success(AiCallEvent::query()->where('trace_id', $traceId)->oldest('occurred_at')->get()->toArray());
    }
}
