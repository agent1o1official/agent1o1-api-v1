<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Pages\PageSharePreview;
use App\Services\Pages\PublicPages;
use Illuminate\Http\JsonResponse;

/** A page's link card, for the server that renders its HTML head; answers for a password page too, with what its owner chose to show. */
final class PublicPageMetaController extends Controller
{
    /** Show it. */
    public function show(string $token, PublicPages $pages, PageSharePreview $preview): JsonResponse
    {
        return ApiResponse::success(['meta' => $preview->for($pages->find($token))]);
    }
}
