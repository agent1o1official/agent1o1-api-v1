<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Pages\PageEvent;
use App\Services\Pages\PageInsights;
use App\Services\Pages\PagePresenter;
use App\Services\Pages\PublicPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A page at its public link, as this visitor gets it (version B when a test puts them there), counted as a view. */
final class PublicPageController extends Controller
{
    /** Show it. */
    public function show(Request $request, string $token, PublicPages $pages, PagePresenter $presenter, PageInsights $insights): JsonResponse
    {
        $page = $pages->find($token);
        $visitor = $insights->visitor($page, $request);
        $variant = $insights->variantFor($page, $visitor);
        $insights->record($page, PageEvent::VIEW, $variant, $visitor);

        return ApiResponse::success(['page' => $presenter->present($page, $page->contentFor($variant) ?? $page->content, locked: ! $pages->unlocked($page, $request))]);
    }
}
