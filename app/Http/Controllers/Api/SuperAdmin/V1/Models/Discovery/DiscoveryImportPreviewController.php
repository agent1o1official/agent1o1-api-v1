<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\Models\Discovery\PreviewImportRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Discovery\ProviderModelImporter;
use App\Services\Admin\Models\Discovery\ProviderModelSelection;
use Illuminate\Http\JsonResponse;

class DiscoveryImportPreviewController
{
    public function __construct(private readonly ProviderModelImporter $importer) {}

    /**
     * What an import would create, attach and skip. Writes nothing.
     */
    public function store(PreviewImportRequest $request, ProviderModelSelection $selection): JsonResponse
    {
        $models = $selection->resolve($request->selection());

        return ApiResponse::success($this->importer->preview($models, $this->importer->options($request->options(), $request->admin())));
    }
}
