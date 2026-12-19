<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Responses\ApiResponse;
use App\Models\Integrations\NodeCategory;
use App\Services\Admin\Catalog\AppEditor;
use Illuminate\Http\JsonResponse;

/** Show one app with its connector, nodes, impact and history. */
final readonly class AppController
{
    public function __construct(private AppEditor $apps) {}

    /** Show it. */
    public function show(NodeCategory $category): JsonResponse
    {
        return ApiResponse::success([...$this->apps->show($category), 'history' => $this->apps->history($category)]);
    }
}
