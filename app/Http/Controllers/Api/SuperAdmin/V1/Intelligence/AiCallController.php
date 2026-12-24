<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiCallEvent;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** Show recent AI calls across the platform, and every step of one trace. */
final readonly class AiCallController
{
    /** The columns a list can be narrowed to one value of. */
    private const array FILTERS = ['status', 'provider', 'model', 'workspace_id', 'run_id', 'trace_id', 'feature', 'price_status'];

    /** List the latest, narrowed by any of the filters, a time span or what they cost at least. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate([
            ...array_fill_keys(self::FILTERS, ['sometimes', 'nullable', 'string', 'max:200']),
            'workspace_id' => ['sometimes', 'nullable', 'uuid'],
            'run_id' => ['sometimes', 'nullable', 'uuid'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
            'min_cost_usd' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ]);

        $calls = AiCallEvent::query()
            ->where(array_filter($request->only(self::FILTERS), filled(...)))
            ->when($request->date('from'), fn (Builder $query, CarbonInterface $from): Builder => $query->where('occurred_at', '>=', $from))
            ->when($request->date('to'), fn (Builder $query, CarbonInterface $to): Builder => $query->where('occurred_at', '<=', $to))
            ->when($request->filled('min_cost_usd'), fn (Builder $query): Builder => $query->where('provider_cost_usd', '>=', $request->float('min_cost_usd')))
            ->latest('occurred_at')->limit(max(1, min($request->integer('limit', 100), 500)))->get();

        return ApiResponse::success($calls->toArray());
    }

    /** Show one trace's steps in order. */
    public function show(string $traceId): JsonResponse
    {
        return ApiResponse::success(AiCallEvent::query()->where('trace_id', $traceId)->oldest('occurred_at')->get()->toArray());
    }
}
