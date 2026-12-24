<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Templates\Template;
use App\Services\Admin\Catalog\CatalogAdmin;
use Illuminate\Http\JsonResponse;

/** Feature, unfeature, hide (unpublish) or show again (publish) many platform templates at once. */
final readonly class TemplateBulkController
{
    public function __construct(private CatalogAdmin $catalog) {}

    /** Do it. */
    public function store(ReasonRequest $request): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['uuid'], 'action' => ['required', 'in:feature,unfeature,unpublish,publish']]);
        $action = $request->string('action')->toString();
        $count = 0;

        foreach (Template::query()->whereNull('workspace_id')->whereKey($request->array('ids'))->get() as $template) {
            match ($action) {
                'unpublish' => $this->catalog->unpublish($request->admin(), $template, $request->reason()),
                'publish' => $this->catalog->republish($request->admin(), $template, $request->reason()),
                default => $this->catalog->change($request->admin(), $template, ['is_featured' => $action === 'feature'], 'catalog.template.updated', $request->reason()),
            };
            $count++;
        }

        return ApiResponse::success(['updated' => $count]);
    }
}
