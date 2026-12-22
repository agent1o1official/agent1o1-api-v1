<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Channels;

use App\Contracts\Channels\PostsToPlaces;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** List where a channel account can post on its own: Slack and Discord channels, and the Telegram groups its bot was added to or has heard from. */
final class ChannelPlaceController extends Controller
{
    private const int CACHE_SECONDS = 60;

    /** List them. */
    public function index(Workspace $workspace, ChannelAccount $account, ChannelManager $channels): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::ChannelView]);
        abort_if($account->workspace_id !== $workspace->id, 404);
        $driver = $channels->for($account->kind);

        if (! $driver instanceof PostsToPlaces) {
            return ApiResponse::error("{$account->kind->label()} can't start a conversation on its own.", 422);
        }

        try {
            $places = Cache::remember("channel-places:{$account->id}", self::CACHE_SECONDS, fn (): array => $driver->places($account));
        } catch (Throwable) {
            return ApiResponse::error("{$account->kind->label()} didn't return its channels. Try again in a moment.", 502);
        }

        return ApiResponse::success(['places' => $places]);
    }
}
