<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Catalog;

use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Catalog\AppEditor;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

/** Change many apps at once. */
final readonly class AppBulkController
{
    public function __construct(private AppEditor $apps) {}

    /** Change them. */
    public function store(ReasonRequest $request): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['uuid'], 'field' => ['required', 'in:status,vendor,functions,featured,active'], 'value' => ['present', ...match ($request->string('field')->toString()) {
            'status' => ['in:operational,degraded,outage,maintenance'],
            'vendor' => ['nullable', 'string', 'exists:catalog_vendors,slug'],
            'featured', 'active' => ['boolean:strict'],
            default => ['nullable', 'array'],
        }]]);

        return ApiResponse::success(['updated' => $this->apps->bulk($request->admin(), Cast::strings($request->array('ids')), $request->string('field')->toString(), $request->input('value'), $request->reason())]);
    }
}
