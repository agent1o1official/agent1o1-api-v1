<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Http\Controllers\Controller;
use App\Services\Agents\ChatPages\ChatPages;
use App\Services\Agents\ChatPages\VisitorChats;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Show a visitor a file they sent; it is served sandboxed, as the bytes are a stranger's. */
final class PublicChatAttachmentController extends Controller
{
    /** Show it. */
    public function show(Request $request, string $slug, string $attachment, ChatPages $pages, VisitorChats $chats): StreamedResponse
    {
        $page = $pages->find($slug) ?? abort(404, 'This page doesn\'t exist or is switched off.');
        abort_unless($pages->isUnlocked($page, $request->header(ChatPages::ACCESS_HEADER)), 403, 'Enter the password to use this page.');
        $thread = $pages->threadFor($page, $request->header(ChatPages::VISITOR_HEADER)) ?? abort(404);
        $file = $chats->file($page, $thread, $attachment) ?? abort(404);

        return Storage::disk(Cast::string($file->getAttribute('disk')))->response(Cast::string($file->getAttribute('path')), Cast::string($file->getAttribute('filename')), [
            'Content-Type' => Cast::string($file->getAttribute('mime_type')),
            'Content-Security-Policy' => 'sandbox',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
