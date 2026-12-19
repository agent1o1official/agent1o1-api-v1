<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Exceptions\Agents\ChatPageLimitReached;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\VisitorMessageRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Agents\ChatPages\ChatPages;
use App\Services\Agents\ChatPages\VisitorChats;
use Illuminate\Http\JsonResponse;

/** Send a visitor's message on a chat page. */
final class PublicChatMessageController extends Controller
{
    /**
     * Send it; the answer shows in the conversation once it is in.
     *
     * @throws ChatPageLimitReached
     */
    public function store(VisitorMessageRequest $request, string $slug, ChatPages $pages, VisitorChats $chats): JsonResponse
    {
        $page = $pages->find($slug) ?? abort(404, 'This page doesn\'t exist or is switched off.');
        abort_unless($pages->isUnlocked($page, $request->header(ChatPages::ACCESS_HEADER)), 403, 'Enter the password to use this page.');
        $thread = $pages->threadFor($page, $request->header(ChatPages::VISITOR_HEADER)) ?? abort(404);
        $files = $request->attachedFiles();

        if ($files !== [] && ! $pages->allowsFiles($page)) {
            return ApiResponse::error('This page doesn\'t take files.', 422, ['attachments' => ['This page doesn\'t take files.']]);
        }

        $chats->send($page, $thread, $request->string('message')->toString(), $files);

        return ApiResponse::success($chats->transcript($page, $thread), 'Message sent.', 202);
    }
}
