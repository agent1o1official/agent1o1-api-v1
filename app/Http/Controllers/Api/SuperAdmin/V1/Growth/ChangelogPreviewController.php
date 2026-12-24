<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/** Render a changelog body the way readers will see it. */
final readonly class ChangelogPreviewController
{
    /** Render it. */
    public function store(AdminRequest $request): JsonResponse
    {
        $request->validate(['body' => ['required', 'string', 'max:50000']]);

        return ApiResponse::success(['html' => Str::markdown($request->string('body')->toString(), ['html_input' => 'strip', 'allow_unsafe_links' => false])]);
    }
}
