<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\SubmitPage;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Pages\PageLimitReached;
use App\Exceptions\Workflows\WorkflowNotPublished;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageSubmission;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Pages\PageInsights;
use App\Services\Pages\PageSubmissions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Members using a page from inside the app, and its history; a test from the builder may use the draft and doesn't count toward the daily limit.
 */
final class PageSubmissionController extends Controller
{
    private const int PER_PAGE = 50;

    /** List the page's submissions, newest first, by status, version, dates and whether tests are included. */
    public function index(Request $request, Workspace $workspace, Page $page, PageInsights $insights): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageView]);
        abort_if($page->workspace_id !== $workspace->id, 404);

        $history = $insights->submissions($page, $this->filters($request))->with(['user', 'run'])->cursorPaginate(self::PER_PAGE);

        return ApiResponse::success([
            'submissions' => $history->getCollection()->map(fn (PageSubmission $submission): array => [
                'id' => $submission->id,
                'status' => $submission->run->status->value ?? 'failed',
                'person' => $submission->user->name ?? null,
                'variant' => $submission->variant,
                'is_test' => $submission->is_test,
                'input' => $submission->input,
                'run_id' => $submission->run_id,
                'created_at' => $submission->created_at,
            ])->all(),
            'next_cursor' => $history->nextCursor()?->encode(),
        ]);
    }

    /**
     * Use the page as the member, or test the draft.
     *
     * @throws PageLimitReached
     * @throws WorkflowNotPublished
     * @throws InsufficientCredits
     */
    public function store(Request $request, Workspace $workspace, Page $page, #[CurrentUser] User $user, SubmitPage $submit, PageSubmissions $submissions, PageInsights $insights): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunTrigger]);
        abort_if($page->workspace_id !== $workspace->id, 404);
        $request->validate(['input' => ['nullable', 'array'], 'test' => ['sometimes', 'boolean'], 'variant' => ['sometimes', Rule::in(['a', 'b'])]]);
        $test = $request->boolean('test');

        if ($test) {
            Gate::authorize('perform', [$workspace, Permission::PageManage]);
        } else {
            abort_if(! $page->isPublished(), 409, 'Publish this page before using it.');
            abort_if(! $page->is_enabled, 409, 'This page is turned off.');
        }

        $variant = $test ? $request->string('variant', 'a')->toString() : $insights->variantFor($page, $insights->visitor($page, $request, $user));
        [$submission] = $submit->handle($page, Cast::array($request->input('input')), $user, test: $test, variant: $variant);

        return ApiResponse::success(['submission' => $submissions->result($submission, $this->contentFor($page, $submission), forMember: true)], 'Run started.', 202);
    }

    /** Read one, with its run. */
    public function show(Workspace $workspace, Page $page, PageSubmission $submission, PageSubmissions $submissions): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageView]);
        abort_if($page->workspace_id !== $workspace->id || $submission->page_id !== $page->id, 404);

        return ApiResponse::success(['submission' => $submissions->result($submission->load('run'), $this->contentFor($page, $submission), forMember: true)]);
    }

    /**
     * Get the content the submission was made on: the draft for a test, the live page otherwise.
     *
     * @return array{blocks: array<int, array{id: string, type: string, width: string, props: array<string, mixed>, children?: array<int, mixed>}>, theme: array<string, mixed>}
     */
    private function contentFor(Page $page, PageSubmission $submission): array
    {
        return $page->contentFor($submission->variant, published: ! $submission->is_test) ?? $page->published_content ?? $page->content;
    }

    /**
     * Read the list's filters.
     *
     * @return array{status: ?string, variant: ?string, include_tests: bool, from: ?string, to: ?string}
     */
    private function filters(Request $request): array
    {
        $request->validate([
            'status' => ['sometimes', Rule::in(array_keys(PageInsights::STATUSES))],
            'variant' => ['sometimes', Rule::in(['a', 'b'])],
            'include_tests' => ['sometimes', 'boolean'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
        ]);

        return [
            'status' => $request->filled('status') ? $request->string('status')->toString() : null,
            'variant' => $request->filled('variant') ? $request->string('variant')->toString() : null,
            'include_tests' => $request->boolean('include_tests', true),
            'from' => $request->filled('from') ? $request->string('from')->toString() : null,
            'to' => $request->filled('to') ? $request->string('to')->toString() : null,
        ];
    }
}
