<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelAvailability;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Show which messaging channels a workspace may connect. */
final readonly class ChannelAvailabilityController
{
    public function __construct(private ChannelAvailability $availability) {}

    /** List them. */
    public function index(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success($this->availability->forWorkspace($workspace, $user));
    }
}
