<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Contracts\Admin\ProviderModelSource;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\Models\Discovery\ProviderModelSyncResource;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Discovery\ProviderModelDiscovery;
use App\Services\Admin\Models\Discovery\ProviderModelSources;
use App\Services\Admin\Models\Discovery\ProviderModelSyncer;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class DiscoverySyncSyncProviderController
{
    public function __construct(
        private readonly ProviderModelSources $sources,
        private readonly ProviderModelDiscovery $discovery,
        private readonly ProviderModelSyncer $syncer,
    ) {}

    public function store(AdminRequest $request, string $provider): JsonResponse
    {
        $source = $this->sources->for($provider);

        abort_if(! $source instanceof ProviderModelSource, Response::HTTP_NOT_FOUND, "There is no model list source for [{$provider}].");

        if (! $source->isAvailable()) {
            return ApiResponse::error("The platform has no key or address for [{$provider}], so its model list cannot be read.", Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($this->syncer->isActive($provider)) {
            return ApiResponse::error("[{$provider}] is already being read.", Response::HTTP_CONFLICT);
        }

        $runs = $this->discovery->dispatch([$provider], 'manual', $request->admin());

        return ApiResponse::success(new ProviderModelSyncResource($runs[0]->refresh())->resolve($request), 'Sync queued.', Response::HTTP_ACCEPTED);
    }
}
