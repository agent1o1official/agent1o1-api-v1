<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\Models\StoreModelRequest;
use App\Http\Requests\Admin\Models\UpdateModelRequest;
use App\Http\Resources\Admin\Models\SuperAdminModelResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Models\SuperAdminModelLifecycleService;
use App\Services\Admin\Models\SuperAdminModelService;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class SuperAdminModelController
{
    public function __construct(
        private readonly SuperAdminModelService $models,
        private readonly SuperAdminModelLifecycleService $lifecycle,
    ) {}

    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['draft', 'active', 'deprecated', 'overdue', 'retired'])]]);

        $models = ModelCatalog::query()
            ->with(['routes', 'minPlan'])
            ->when($request->filled('q'), function (Builder $query) use ($request): void {
                $term = '%'.addcslashes($request->string('q')->toString(), '\\%_').'%';

                $query->where(fn (Builder $inner): Builder => $inner->whereLike('slug', $term)->orWhereLike('display_name', $term)->orWhereLike('brand', $term));
            })
            ->when($request->has('internal'), fn (Builder $query): Builder => $query->where('is_internal', $request->boolean('internal')))
            ->orderBy('is_internal')
            ->orderBy('sort_order')
            ->orderBy('slug')
            ->limit(500)
            ->get()
            ->map(fn (ModelCatalog $model): array => new SuperAdminModelResource($model)->resolve($request))
            // The status is worked out by the resource (it depends on dates), so filter on its output.
            ->filter(fn (array $model): bool => ! $request->filled('status') || $model['status'] === $request->string('status')->toString())
            ->values();

        return ApiResponse::success($models->all());
    }

    public function show(AdminRequest $request, ModelCatalog $model): JsonResponse
    {
        $model->load(['routes', 'minPlan']);

        return ApiResponse::success([
            ...new SuperAdminModelResource($model)->resolve($request),
            'used_by' => $this->lifecycle->usage($model),
        ]);
    }

    public function store(StoreModelRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->safe()->except(['reason']);
        $model = $this->models->create(
            $request->admin(),
            $payload,
            $request->string('reason')->toString(),
        );

        return ApiResponse::created(
            new SuperAdminModelResource($model->load(['routes', 'minPlan']))->resolve($request),
            'Model created. It is switched off until it has an enabled route.',
        );
    }

    public function update(UpdateModelRequest $request, ModelCatalog $model): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->safe()->except(['reason', 'totp_code']);
        $model = $this->models->update(
            $request->admin(),
            $model,
            $payload,
            $request->string('reason')->toString(),
        );

        return ApiResponse::success(new SuperAdminModelResource($model->load(['routes', 'minPlan']))->resolve($request), 'Model updated.');
    }
}
