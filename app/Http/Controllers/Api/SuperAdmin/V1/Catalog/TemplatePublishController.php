<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Templates\Template;
use App\Services\Admin\Catalog\CatalogAdmin;
use Illuminate\Http\JsonResponse;

/** Offer a workspace's template to everyone. */
final readonly class TemplatePublishController
{
    public function __construct(private CatalogAdmin $catalog) {}

    /** Publish it as a platform copy. */
    public function store(ReasonRequest $request, Template $template): JsonResponse
    {
        return ApiResponse::created($this->catalog->publish($request->admin(), $template, $request->reason())->only(['id', 'type', 'name', 'slug']), 'Template published for everyone.');
    }
}
