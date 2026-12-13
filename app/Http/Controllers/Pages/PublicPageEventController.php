<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Pages\PageEvent;
use App\Services\Pages\PageInsights;
use App\Services\Pages\PublicPages;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** The visitor started filling in a page, or clicked its badge. */
final class PublicPageEventController extends Controller
{
    /** Count it. */
    public function store(Request $request, string $token, PublicPages $pages, PageInsights $insights): Response
    {
        $page = $pages->find($token);
        $request->validate(['type' => ['required', Rule::in(PageEvent::REPORTABLE)]]);
        $visitor = $insights->visitor($page, $request);
        $insights->record($page, $request->string('type')->toString(), $insights->variantFor($page, $visitor), $visitor);

        return ApiResponse::noContent();
    }
}
