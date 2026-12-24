<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages;

use App\Enums\Pages\PageAccess;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Pages\PageAccessTokens;
use App\Services\Pages\PageInsights;
use App\Services\Pages\PagePresenter;
use App\Services\Pages\PublicPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Open a password page, handing back the token that keeps it open for a while. */
final class PublicPageUnlockController extends Controller
{
    /** Check the password. */
    public function store(Request $request, string $token, PublicPages $pages, PageAccessTokens $tokens, PagePresenter $presenter, PageInsights $insights): JsonResponse
    {
        $page = $pages->find($token);
        abort_if($page->access !== PageAccess::Password, 404);
        $request->validate(['password' => ['required', 'string', 'max:200']]);

        $access = $tokens->attempt($page, $request->string('password')->toString());

        if ($access === null) {
            return ApiResponse::validationError(['password' => ['That password isn\'t right.']]);
        }

        $variant = $insights->variantFor($page, $insights->visitor($page, $request));

        return ApiResponse::success(['access_token' => $access, 'page' => $presenter->present($page, $page->contentFor($variant) ?? $page->content)]);
    }
}
