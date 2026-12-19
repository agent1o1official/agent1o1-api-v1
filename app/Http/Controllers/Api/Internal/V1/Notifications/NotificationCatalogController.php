<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Show every kind of notification, so the frontend can build its settings page and bell. */
final class NotificationCatalogController extends Controller
{
    /** List the categories and their events. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(['categories' => NotificationType::categorizedCatalog()]);
    }
}
