<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages;

use App\Actions\Pages\SubmitPage;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Pages\PageLimitReached;
use App\Exceptions\Runs\TooManyRunningWorkflows;
use App\Exceptions\Workflows\WorkflowNotPublished;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Pages\PageSubmission;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Pages\PageInsights;
use App\Services\Pages\PageSubmissions;
use App\Services\Pages\PublicPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Use a page at its public link, and read the result back with the secret the submission returned.
 *
 * What is the owner's to fix (credits, an unpublished Playbook) reaches the
 * visitor only as "can't run right now".
 */
final class PublicPageSubmissionController extends Controller
{
    public const string SECRET_HEADER = 'X-Submission-Secret';

    /**
     * Submit it.
     *
     * @throws PageLimitReached
     */
    public function store(Request $request, string $token, PublicPages $pages, SubmitPage $submit, PageSubmissions $submissions, PageInsights $insights): JsonResponse
    {
        $page = $pages->find($token);
        abort_unless($pages->unlocked($page, $request), 403, 'Enter the password to use this page.');
        $request->validate(['input' => ['nullable', 'array']]);
        $variant = $insights->variantFor($page, $insights->visitor($page, $request));

        try {
            [$submission, $secret] = $submit->handle($page, Cast::array($request->input('input')), null, hash_hmac('sha256', (string) $request->ip(), config()->string('app.key')), variant: $variant);
        } catch (InsufficientCredits|TooManyRunningWorkflows|WorkflowNotPublished) {
            return ApiResponse::error('This page can\'t run right now. Please try again later.', 503);
        }

        return ApiResponse::success([
            'submission' => $submissions->result($submission, $page->contentFor($submission->variant) ?? $page->published_content ?? $page->content, forMember: false),
            'secret' => $secret,
        ], 'Run started.', 202);
    }

    /** Read a result, with its secret. */
    public function show(Request $request, string $token, string $submission, PublicPages $pages, PageSubmissions $submissions): JsonResponse
    {
        $page = $pages->find($token);
        abort_unless(Str::isUuid($submission), 404);

        $found = PageSubmission::query()->where('page_id', $page->id)->whereKey($submission)->with('run')->first();
        abort_if(! $found instanceof PageSubmission || ! $submissions->secretMatches($found, $request->header(self::SECRET_HEADER)), 404);

        return ApiResponse::success(['submission' => $submissions->result($found, $page->contentFor($found->variant) ?? $page->published_content ?? $page->content, forMember: false)]);
    }
}
