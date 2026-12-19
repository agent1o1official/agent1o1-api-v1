<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Notifications;

use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Notifications\ChangelogRead;
use App\Services\Notifications\ChangelogFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Count a member's unread changelog entries, and mark them, or one of them, read. */
final readonly class ChangelogReadController
{
    public function __construct(private ChangelogFeed $feed) {}

    /** Count the unread ones. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success(['unread' => $user instanceof User ? $this->feed->unread($user) : 0]);
    }

    /** Mark every visible entry read. */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            foreach ($this->feed->visible($user)->whereNotIn('id', ChangelogRead::query()->where('user_id', $user->id)->select('changelog_entry_id'))->pluck('id') as $id) {
                ChangelogRead::query()->firstOrCreate(['changelog_entry_id' => $id, 'user_id' => $user->id], ['read_at' => now()]);
            }
        }

        return ApiResponse::success(['unread' => 0]);
    }

    /** Mark one visible entry read. */
    public function update(Request $request, string $entry): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ApiResponse::success(['unread' => 0]);
        }

        $id = $this->feed->visible($user)->whereKey($entry)->value('id') ?? abort(404);
        ChangelogRead::query()->firstOrCreate(['changelog_entry_id' => $id, 'user_id' => $user->id], ['read_at' => now()]);

        return ApiResponse::success(['unread' => $this->feed->unread($user)]);
    }
}
