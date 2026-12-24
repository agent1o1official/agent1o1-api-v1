<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Orb\FeedbackRating;
use App\Enums\Orb\FeedbackStatus;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\ThreadKind;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Jobs\Orb\LearnFromFeedbackJob;
use App\Models\Auth\User;
use App\Models\Orb\Message;
use App\Models\Orb\MessageFeedback;
use App\Models\Orb\OrbSettings;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Rate one of Orb's replies; a comment also teaches Orb the member's style, once they agreed to that. */
final class MessageFeedbackController extends Controller
{
    /** Rate it; rating again replaces the first. */
    public function store(Request $request, Workspace $workspace, Message $message, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeMessage($workspace, $message, $user);
        $request->validate(['rating' => ['required', Rule::enum(FeedbackRating::class)], 'comment' => ['nullable', 'string', 'max:2000']]);
        $learns = $request->filled('comment') && $message->thread->kind !== ThreadKind::Private && OrbSettings::for($workspace->id, $user->id)->style_learning === true;

        $feedback = MessageFeedback::query()->updateOrCreate(['message_id' => $message->id], [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'rating' => $request->string('rating')->toString(),
            'comment' => $request->filled('comment') ? $request->string('comment')->trim()->toString() : null,
            'status' => $learns ? FeedbackStatus::Pending : FeedbackStatus::Kept,
            'applied_change' => null,
        ]);

        if ($learns) {
            dispatch(new LearnFromFeedbackJob($feedback->id));
        }

        return ApiResponse::success(['feedback' => $feedback->refresh()->only(['rating', 'comment', 'status', 'applied_change'])], 'Thanks for telling us.');
    }

    /** Take the rating back; a style it taught stays until it is changed. */
    public function destroy(Workspace $workspace, Message $message, #[CurrentUser] User $user): Response
    {
        $this->authorizeMessage($workspace, $message, $user);
        MessageFeedback::query()->where('message_id', $message->id)->delete();

        return ApiResponse::noContent();
    }

    /** Check the message is one of Orb's, in the member's own chat. */
    private function authorizeMessage(Workspace $workspace, Message $message, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_if($message->thread->workspace_id !== $workspace->id || $message->thread->user_id !== $user->id || $message->thread->hasExpired() || $message->role !== MessageRole::Orb, 404);
    }
}
