<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Contracts\Admin\ProviderModelSource;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\Models\Discovery\ProviderModelSyncResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderModelSync;
use App\Services\Admin\Models\Discovery\ProviderModelDiscovery;
use App\Services\Admin\Models\Discovery\ProviderModelSources;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class DiscoverySyncSyncAllController
{
    public function __construct(
        private readonly ProviderModelSources $sources,
        private readonly ProviderModelDiscovery $discovery,
    ) {}

    /**
     * Reads every listable provider (or the ones named) in the background.
     * Providers already being read are left out.
     */
    public function store(AdminRequest $request): JsonResponse
    {
        $available = array_map(fn (ProviderModelSource $source): string => $source->provider(), $this->sources->available());

        $validated = $request->validate([
            'providers' => ['sometimes', 'array', 'min:1'],
            'providers.*' => ['string', Rule::in($available)],
        ]);

        $runs = $this->discovery->dispatch(isset($validated['providers']) ? Cast::strings($validated['providers']) : $available, 'manual', $request->admin());

        if ($runs === []) {
            return ApiResponse::error('Every provider asked for is already being read, or none can be listed.', Response::HTTP_CONFLICT);
        }

        return ApiResponse::success(ProviderModelSyncResource::collection(array_map(fn (ProviderModelSync $run): ProviderModelSync => $run->refresh(), $runs))->resolve($request), 'Sync queued.', Response::HTTP_ACCEPTED);
    }
}
