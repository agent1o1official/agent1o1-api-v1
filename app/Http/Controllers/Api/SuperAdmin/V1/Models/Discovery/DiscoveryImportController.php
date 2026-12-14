<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\Models\Discovery\ImportProviderModelsRequest;
use App\Http\Resources\Admin\Models\Discovery\ProviderModelImportResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderModelImport;
use App\Services\Admin\Models\Discovery\ProviderModelImporter;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class DiscoveryImportController
{
    public function __construct(private readonly ProviderModelImporter $importer) {}

    public function index(AdminRequest $request): JsonResponse
    {
        return ApiResponse::paginated(ProviderModelImportResource::collection(
            ProviderModelImport::query()->latest()->latest('id')->paginate(min(200, (int) $request->integer('per_page', 25))),
        ));
    }

    /**
     * One import run with its per-model results: poll this for progress.
     */
    public function show(AdminRequest $request, ProviderModelImport $import): JsonResponse
    {
        return ApiResponse::success(new ProviderModelImportResource($import)->resolve($request));
    }

    /**
     * Imports the models: during the request when there are few, otherwise
     * in queued chunks (202, poll the run).
     */
    public function store(ImportProviderModelsRequest $request): JsonResponse
    {
        $import = $this->importer->import($request->admin(), $request->selection(), $request->options(), $request->string('reason')->toString());
        $data = new ProviderModelImportResource($import)->resolve($request);

        return $import->status->isFinished()
            ? ApiResponse::created($data, 'Import finished. New entries are switched off until you enable a route and switch them on.')
            : ApiResponse::success($data, 'Import queued. Poll the run for progress.', Response::HTTP_ACCEPTED);
    }
}
