<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\NodeCategory;
use App\Services\Admin\Catalog\AppEditor;
use Illuminate\Http\JsonResponse;

/** Move an app up or down in the Apps panel. */
final readonly class AppMoveController
{
    public function __construct(private AppEditor $apps) {}

    /** Move it. */
    public function store(ReasonRequest $request, NodeCategory $category): JsonResponse
    {
        $request->validate(['direction' => ['required', 'in:up,down']]);
        $this->apps->move($request->admin(), $category, $request->string('direction')->toString(), $request->reason());

        return ApiResponse::success(null, 'App moved.');
    }
}
