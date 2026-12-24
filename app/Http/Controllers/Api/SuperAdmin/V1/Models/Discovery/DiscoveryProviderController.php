<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Contracts\Admin\ProviderModelSource;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\Models\Discovery\DiscoveryProviderResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderListing;
use App\Models\Admin\ProviderModelSync;
use App\Services\Admin\Models\Discovery\ProviderModelSources;
use App\Services\Ai\Routing\ProviderPauses;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class DiscoveryProviderController
{
    public function __construct(
        private readonly ProviderModelSources $sources,
        private readonly ProviderPauses $pauses,
    ) {}

    /**
     * Every provider discovery can list, with its last sync and what it has
     * staged: the strip of cards at the top of the screen.
     */
    public function index(AdminRequest $request): JsonResponse
    {
        $newWindow = Cast::int(config('model_discovery.new_window_days', 7));
        /** @param Builder<ProviderListing> $query */
        $count = fn (Builder $query): array => $query
            ->toBase()
            ->selectRaw('provider, count(*) as aggregate')
            ->groupBy('provider')
            ->pluck('aggregate', 'provider')
            ->all();

        $counts = [
            'total' => $count(ProviderListing::query()),
            'available' => $count(ProviderListing::query()->available()),
            'new' => $count(ProviderListing::query()->available()->recentlyAdded($newWindow)),
            'linked' => $count(ProviderListing::query()->linked()),
            'ignored' => $count(ProviderListing::query()->ignored()),
            'missing' => $count(ProviderListing::query()->missing()),
        ];

        $paused = $this->pauses->all();

        $providers = array_map(fn (ProviderModelSource $source): array => [
            'provider' => $source->provider(),
            'label' => $source->label(),
            'driver' => $source->driver(),
            'available' => $source->isAvailable(),
            'paused' => array_key_exists($source->provider(), $paused),
            'last_sync' => ProviderModelSync::query()->where('provider', $source->provider())->latest()->latest('id')->first(),
            'counts' => array_map(fn (array $byProvider): int => Cast::int(($byProvider[$source->provider()] ?? 0)), $counts),
        ], $this->sources->all());

        return ApiResponse::success(DiscoveryProviderResource::collection($providers)->resolve($request));
    }
}
