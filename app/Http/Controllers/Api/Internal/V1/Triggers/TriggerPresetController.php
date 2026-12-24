<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Triggers;

use App\Data\Triggers\TriggerPreset;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** List the trigger picker's presets. */
final class TriggerPresetController extends Controller
{
    /** List them by category. */
    public function index(): JsonResponse
    {
        $presets = [];

        foreach (TriggerPreset::all() as $preset) {
            $presets[$preset->category][] = $preset->toArray();
        }

        return ApiResponse::success(['presets' => $presets]);
    }
}
