<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\Models\Discovery\ProviderModelSyncResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderModelSync;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\JsonResponse;

class DiscoverySyncController
{
    /**
     * The history of sync runs, newest first.
     */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['provider' => ['sometimes', 'string', 'max:60']]);

        return ApiResponse::paginated(ProviderModelSyncResource::collection(
            ProviderModelSync::query()
                ->when($request->filled('provider'), fn (Builder $query): Builder => $query->where('provider', $request->string('provider')->toString()))
                ->latest()
                ->latest('id')
                ->paginate(min(200, (int) $request->integer('per_page', 50))),
        ));
    }
}
