<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\Models\Discovery\ImportRuleRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderModelImportRule;
use App\Services\Admin\Models\Discovery\ProviderModelFilter;
use App\Services\Admin\Models\Discovery\ProviderModelSettings;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class DiscoveryRuleController
{
    public function __construct(
        private readonly ProviderModelSettings $settings,
        private readonly ProviderModelFilter $filter,
    ) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success(ProviderModelImportRule::query()->with('superAdmin')->orderBy('name')->get()->map(fn (ProviderModelImportRule $rule): array => $this->rule($rule))->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(ProviderModelImportRule $rule): array
    {
        return [
            'id' => $rule->id,
            'name' => $rule->name,
            'filter' => $rule->filter,
            'options' => $rule->options,
            'is_enabled' => $rule->is_enabled,
            'created_by' => $rule->superAdmin?->name,
            'matching_now' => $this->filter->query([...$rule->filter, 'status' => 'available'])->count(),
            'last_run_at' => $rule->last_run_at,
            'last_imported' => $rule->last_imported,
            'last_import_id' => $rule->last_import_id,
            'created_at' => $rule->created_at,
        ];
    }

    public function store(ImportRuleRequest $request): JsonResponse
    {
        /** @var array{name: string, filter: array<string, mixed>, options: array<string, mixed>, is_enabled?: bool} $data */
        $data = $request->ruleData();
        $rule = $this->settings->createRule($request->admin(), $data, $request->string('reason')->toString());

        return ApiResponse::created($this->rule($rule->load('superAdmin')), 'Rule saved. It applies to models found from the next nightly run.');
    }

    public function update(ImportRuleRequest $request, ProviderModelImportRule $rule): JsonResponse
    {
        $rule = $this->settings->updateRule($request->admin(), $rule, $request->ruleData(), $request->string('reason')->toString());

        return ApiResponse::success($this->rule($rule->load('superAdmin')), 'Rule updated.');
    }

    public function destroy(ReasonRequest $request, ProviderModelImportRule $rule): Response
    {
        $this->settings->deleteRule($request->admin(), $rule, $request->string('reason')->toString());

        return ApiResponse::noContent();
    }
}
