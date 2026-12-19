<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Actions\Orb\ReceiveMessage;
use App\Data\Orb\IncomingMessage;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orb\SendMessageRequest;
use App\Http\Resources\Orb\MessageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Rules\Artifacts\MessageFiles;
use App\Services\Artifacts\StoreMessageFiles;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Send Orb a message from the app; the answer streams on `orb.{user}`. */
final class MessageController extends Controller
{
    /** Send it. */
    public function store(SendMessageRequest $request, Workspace $workspace, #[CurrentUser] User $user, ReceiveMessage $receive, StoreMessageFiles $store): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $files = $store->handle($workspace, $user, MessageFiles::uploaded($request));
        $message = $receive->handle(new IncomingMessage(
            $user,
            $workspace,
            $request->string('text')->toString(),
            [...Cast::strings($request->input('attachments') ?? []), ...$files],
            'web',
            $request->filled('topic_id') ? $request->string('topic_id')->toString() : null,
        ));

        return ApiResponse::created(['message' => MessageResource::make($message)], 'Sent.');
    }
}
