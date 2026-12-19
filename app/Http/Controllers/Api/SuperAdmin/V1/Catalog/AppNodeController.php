<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\NodeCategory;
use App\Services\Admin\Catalog\AppEditor;
use Illuminate\Http\JsonResponse;

/** Flag one of an app's nodes as beta, deprecated or hidden. */
final readonly class AppNodeController
{
    public function __construct(private AppEditor $apps) {}

    /** Set or clear the flag. */
    public function update(ReasonRequest $request, NodeCategory $category, string $type): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'in:beta,deprecated,hidden'], 'note' => ['nullable', 'string', 'max:300']]);
        $this->apps->setNodeStatus($request->admin(), $category, $type, $request->filled('status') ? $request->string('status')->toString() : null, $request->filled('note') ? $request->string('note')->toString() : null, $request->reason());

        return ApiResponse::success($this->apps->nodes($category));
    }
}
