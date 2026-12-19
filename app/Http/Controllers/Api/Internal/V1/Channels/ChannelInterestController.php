<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Enums\Channels\ChannelKind;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Channels\ChannelInterest;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Ask to hear when a channel that isn't offered yet opens. */
final readonly class ChannelInterestController
{
    /** Ask. */
    public function store(Workspace $workspace, string $kind, #[CurrentUser] User $user): JsonResponse
    {
        ChannelInterest::query()->firstOrCreate(['kind' => ChannelKind::from($kind)->value, 'workspace_id' => $workspace->id, 'user_id' => $user->id]);

        return ApiResponse::created(null, 'We will tell you when it opens.');
    }
}
