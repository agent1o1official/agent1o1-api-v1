<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Models\Discovery\ProviderModelComparison;
use Illuminate\Http\JsonResponse;

class DiscoveryCompareController
{
    public function __construct(private readonly ProviderModelComparison $comparison) {}

    /**
     * One model across every provider: price, margin per plan, and where it
     * sits in the catalog entry's routes.
     */
    public function show(AdminRequest $request): JsonResponse
    {
        $request->validate(['canonical_key' => ['required', 'string', 'max:255']]);

        return ApiResponse::success($this->comparison->compare($request->string('canonical_key')->toString()));
    }
}
