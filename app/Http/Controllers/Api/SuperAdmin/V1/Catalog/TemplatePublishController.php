<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Templates\Template;
use App\Services\Admin\Catalog\CatalogAdmin;
use Illuminate\Http\JsonResponse;

/** Offer a workspace's template to everyone, or show a hidden platform template again. */
final readonly class TemplatePublishController
{
    public function __construct(private CatalogAdmin $catalog) {}

    /** Publish it as a platform copy, or show a hidden platform one again. */
    public function store(ReasonRequest $request, Template $template): JsonResponse
    {
        if ($template->workspace_id === null) {
            return ApiResponse::success($this->catalog->republish($request->admin(), $template, $request->reason())->only(['id', 'type', 'name', 'slug', 'hidden_at']), 'Template shown to everyone again.');
        }

        return ApiResponse::created($this->catalog->publish($request->admin(), $template, $request->reason())->only(['id', 'type', 'name', 'slug']), 'Template published for everyone.');
    }
}
