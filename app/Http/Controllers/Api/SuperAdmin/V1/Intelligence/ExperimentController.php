<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Intelligence;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Experiment;
use App\Services\Admin\Intelligence\ExperimentLab;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** List, show with results and create experiments. */
final readonly class ExperimentController
{
    public function __construct(private ExperimentLab $lab) {}

    /** List them, newest first. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(Experiment::query()->latest()->limit(200)->get()->toArray());
    }

    /** Show one with how each variant is doing. */
    public function show(Experiment $experiment): JsonResponse
    {
        return ApiResponse::success([...$experiment->toArray(), 'results' => $this->lab->results($experiment)]);
    }

    /** Create one, as a draft. */
    public function store(AdminRequest $request): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'key' => ['required', 'string', 'max:80', 'alpha_dash', Rule::unique('experiments', 'key')],
            'name' => ['required', 'string', 'max:160'],
            'hypothesis' => ['nullable', 'string', 'max:2000'],
            'variants' => ['required', 'array', 'min:2', 'max:6'],
            'variants.*.key' => ['required', 'string', 'max:64', 'distinct'],
            'variants.*.weight' => ['required', 'integer', 'min:0', 'max:100'],
            'variants.*.settings' => ['sometimes', 'array'],
            'guard_threshold' => ['nullable', 'numeric'],
        ]);

        return ApiResponse::created($this->lab->create($request->admin(), $data)->toArray());
    }
}
