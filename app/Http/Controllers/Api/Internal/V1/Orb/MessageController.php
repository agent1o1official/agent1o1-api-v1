<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Actions\Orb\ReceiveMessage;
use App\Data\Orb\IncomingMessage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orb\SendMessageRequest;
use App\Http\Resources\Orb\MessageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Send Orb a message from the app; the answer streams on `orb.{user}`. */
final class MessageController extends Controller
{
    /** Send it. */
    public function store(SendMessageRequest $request, Workspace $workspace, #[CurrentUser] User $user, ReceiveMessage $receive): JsonResponse
    {
        $message = $receive->handle(new IncomingMessage(
            $user,
            $workspace,
            $request->string('text')->toString(),
            Cast::strings($request->input('attachments', [])),
            'web',
            $request->filled('topic_id') ? $request->string('topic_id')->toString() : null,
        ));

        return ApiResponse::created(['message' => MessageResource::make($message)], 'Sent.');
    }
}
