<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelPriceVersion;
use Illuminate\Http\JsonResponse;

class SuperAdminModelPriceVersionsController
{
    /**
     * Every price this model has had, newest first.
     */
    public function index(ModelPrice $price): JsonResponse
    {
        return ApiResponse::success($price->versions()
            ->orderByDesc('version')
            ->get()
            ->map(fn (ModelPriceVersion $version): array => [
                'id' => $version->id,
                'version' => $version->version,
                'input_per_mtok' => $version->input_per_mtok,
                'output_per_mtok' => $version->output_per_mtok,
                'cache_read_per_mtok' => $version->cache_read_per_mtok,
                'cache_write_per_mtok' => $version->cache_write_per_mtok,
                'long_context_threshold' => $version->long_context_threshold,
                'long_input_per_mtok' => $version->long_input_per_mtok,
                'long_output_per_mtok' => $version->long_output_per_mtok,
                'status' => $version->status->value,
                'source' => $version->source->value,
                'changed_by' => $version->changed_by,
                'effective_from' => $version->effective_from,
                'effective_to' => $version->effective_to,
            ])
            ->all());
    }
}
