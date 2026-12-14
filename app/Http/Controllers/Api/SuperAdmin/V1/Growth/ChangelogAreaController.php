<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Responses\ApiResponse;
use App\Models\Notifications\ChangelogEntry;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

/** List the areas changelog entries can be filed under, with how many are in each. */
final readonly class ChangelogAreaController
{
    /** List them. */
    public function index(): JsonResponse
    {
        $counts = array_count_values(array_merge(...array_map(Cast::strings(...), ChangelogEntry::query()->pluck('areas')->all())));

        return ApiResponse::success(array_map(fn (string $area): array => ['area' => $area, 'entries' => $counts[$area] ?? 0], Cast::strings(config()->array('broadcasts.changelog_areas'))));
    }
}
