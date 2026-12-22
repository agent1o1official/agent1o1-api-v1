<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Enums\Runs\RunStatus;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\CustomerRunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\Run;
use App\Services\Admin\Audit\AdminAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** List and show any workspace's runs. */
final readonly class RunController
{
    public function __construct(private AdminAudit $audit) {}

    /** List runs, newest first, by status, workspace, user or time. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::enum(RunStatus::class)], 'workspace_id' => ['nullable', 'uuid'], 'user_id' => ['nullable', 'uuid'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $runs = Run::query()->with('workspace')
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('workspace_id'), fn (Builder $query): Builder => $query->where('workspace_id', $request->string('workspace_id')->toString()))
            ->when($request->filled('user_id'), fn (Builder $query): Builder => $query->where('triggered_by', $request->string('user_id')->toString()))
            ->when($request->filled('from'), fn (Builder $query): Builder => $query->where('created_at', '>=', CarbonImmutable::parse($request->string('from')->toString())->utc()))
            ->when($request->filled('to'), fn (Builder $query): Builder => $query->where('created_at', '<=', $this->latestMoment($request->string('to')->toString())))
            ->when($request->boolean('with_error'), fn (Builder $query): Builder => $query->whereNotNull('error'))->latest()->orderByDesc('id')
            ->cursorPaginate($request->perPage(50));

        return ApiResponse::cursorPaginated(CustomerRunResource::collection($runs));
    }

    /** Show one; the look is audited. */
    public function show(AdminRequest $request, Run $run): JsonResponse
    {
        $this->audit->record($request->admin(), 'runs.viewed', $run);

        return ApiResponse::success(CustomerRunResource::make($run->load('workspace'))->resolve($request));
    }

    /** Get the latest moment to list, in UTC; a date without a time includes that whole day. */
    private function latestMoment(string $to): CarbonImmutable
    {
        $moment = CarbonImmutable::parse($to)->utc();

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1 ? $moment->endOfDay() : $moment;
    }
}
