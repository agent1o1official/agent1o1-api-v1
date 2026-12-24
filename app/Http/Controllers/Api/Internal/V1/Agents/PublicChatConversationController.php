<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Agents\ChatPages\ChatPages;
use App\Services\Agents\ChatPages\HumanCheck;
use App\Services\Agents\ChatPages\VisitorChats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Start a visitor's conversation on a chat page, and show it back to them. */
final class PublicChatConversationController extends Controller
{
    public function __construct(private readonly ChatPages $pages) {}

    /** Start one; nothing is stored until the first message. */
    public function store(Request $request, string $slug, HumanCheck $check): JsonResponse
    {
        $page = $this->pages->find($slug) ?? abort(404, 'This page doesn\'t exist or is switched off.');
        abort_unless($this->pages->isUnlocked($page, $request->header(ChatPages::ACCESS_HEADER)), 403, 'Enter the password to use this page.');
        $request->validate(['turnstile_token' => ['nullable', 'string', 'max:2048']]);

        if (! $check->passes($request->filled('turnstile_token') ? $request->string('turnstile_token')->toString() : null, $request->ip())) {
            return ApiResponse::error('Please complete the check before starting a chat.', 422);
        }

        return ApiResponse::created(['visitor_token' => $this->pages->visitorToken($page, (string) Str::uuid7())]);
    }

    /** Show what was said and whether an answer is coming. */
    public function show(Request $request, string $slug, VisitorChats $chats): JsonResponse
    {
        $page = $this->pages->find($slug) ?? abort(404, 'This page doesn\'t exist or is switched off.');
        abort_unless($this->pages->isUnlocked($page, $request->header(ChatPages::ACCESS_HEADER)), 403, 'Enter the password to use this page.');
        $thread = $this->pages->threadFor($page, $request->header(ChatPages::VISITOR_HEADER)) ?? abort(404);

        return ApiResponse::success($chats->transcript($page, $thread));
    }
}
