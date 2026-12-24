<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Artifacts\Artifact;
use App\Services\Agents\ChatPages\ChatPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Show an agent's public chat page to a visitor; a locked page gives away only its title. */
final class PublicChatPageController extends Controller
{
    /** Show it. */
    public function show(Request $request, string $slug, ChatPages $pages): JsonResponse
    {
        $page = $pages->find($slug) ?? abort(404, 'This page doesn\'t exist or is switched off.');
        $unlocked = $pages->isUnlocked($page, $request->header(ChatPages::ACCESS_HEADER));
        $branding = $pages->showsBranding($page);

        return ApiResponse::success(['page' => [
            'slug' => $page->channelAccount->external_id,
            'title' => $pages->title($page),
            'description' => $unlocked ? $page->agent->description : null,
            'greeting' => $unlocked ? $pages->greeting($page) : null,
            'icon' => $page->agent->icon,
            'color' => $page->agent->color,
            'needs_password' => $pages->needsPassword($page),
            'branding' => ['show' => $branding, 'url' => $branding ? rtrim(config()->string('app.frontend_url'), '/').'/signup?utm_source=agent_page_badge&utm_medium=referral&utm_campaign=chat_page' : null],
            'max_message_chars' => config()->integer('channels.web.max_message_chars'),
            'attachments' => [
                'enabled' => $pages->allowsFiles($page),
                'max_files' => config()->integer('channels.web.files_per_message'),
                'max_kilobytes' => config()->integer('channels.web.max_file_kilobytes'),
                'mime_types' => [...Artifact::IMAGE_MIME_TYPES, 'application/pdf', 'text/plain', 'text/csv', 'text/markdown'],
            ],
        ]]);
    }
}
