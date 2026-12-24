<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Data\Orb\Meeting;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Orb\MeetingPrep;
use App\Models\Orb\Task;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Meetings\MeetingPreparer;
use App\Services\Orb\Meetings\UpcomingMeetings;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

/** List the member's meetings in the next days, and prepare one now. */
final class MeetingController extends Controller
{
    private const int DAYS = 3;

    public function __construct(private readonly UpcomingMeetings $meetings) {}

    /** List them, with which were prepared. */
    public function index(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        if (! $this->meetings->isConnected($workspace->id, $user)) {
            return ApiResponse::success(['connected' => false, 'meetings' => []]);
        }

        try {
            $upcoming = $this->meetings->until($workspace->id, $user, CarbonImmutable::now()->addDays(self::DAYS));
        } catch (Throwable $exception) {
            report($exception);

            return ApiResponse::error('Your calendar couldn\'t be read. Try again in a moment, or reconnect it in Apps.', 502);
        }

        $prepared = MeetingPrep::query()->whereNotNull('run_id')->whereIn('event_key', array_map(fn (Meeting $meeting): string => $meeting->key(), $upcoming))->whereIn('task_id', Task::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->select('id'))->pluck('event_key')->all();

        return ApiResponse::success(['connected' => true, 'meetings' => array_map(fn (Meeting $meeting): array => [
            'key' => $meeting->key(),
            'title' => $meeting->title,
            'starts_at' => $meeting->startsAt,
            'ends_at' => $meeting->endsAt,
            'guests' => $meeting->guests,
            'external' => $meeting->external,
            'link' => $meeting->link,
            'prepared' => in_array($meeting->key(), $prepared, true),
        ], $upcoming)]);
    }

    /** Prepare one now. */
    public function store(Request $request, Workspace $workspace, #[CurrentUser] User $user, MeetingPreparer $preparer): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $request->validate(['key' => ['required', 'string', 'size:64']]);
        $meeting = array_find($this->meetings->until($workspace->id, $user, CarbonImmutable::now()->addDays(self::DAYS)), fn (Meeting $meeting): bool => $meeting->key() === $request->string('key')->toString());
        abort_unless($meeting instanceof Meeting, 404, 'That meeting is no longer on your calendar.');
        $task = $preparer->taskFor($workspace, $user);
        $run = $preparer->prepare($task->loadMissing(['workspace', 'thread.runtimeSession']), $meeting);

        return ApiResponse::success(['task_id' => $task->id, 'run_id' => $run instanceof Run ? $run->id : null], $run instanceof Run ? 'Preparing.' : 'This meeting is already prepared.', 202);
    }
}
