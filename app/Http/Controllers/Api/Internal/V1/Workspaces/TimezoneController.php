<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workspaces;

use App\Http\Responses\ApiResponse;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;

/** List the time zones a workspace or schedule can use, with their current offset. */
final class TimezoneController
{
    /** List them. */
    public function index(): JsonResponse
    {
        $now = new DateTimeImmutable;

        return ApiResponse::success(['timezones' => array_map(function (string $name) use ($now): array {
            $offset = new DateTimeZone($name)->getOffset($now);

            return ['id' => $name, 'offset' => sprintf('%s%02d:%02d', $offset < 0 ? '-' : '+', intdiv(abs($offset), 3600), intdiv(abs($offset) % 3600, 60))];
        }, DateTimeZone::listIdentifiers())]);
    }
}
