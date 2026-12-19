<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\RunShare;
use App\Models\Workflows\Workflow;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** See every public link to a run, and take one down. */
final readonly class RunShareController
{
    public function __construct(private AdminAudit $audit) {}

    /** List them, newest or most opened first; the link itself is never shown. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['active', 'revoked', 'expired'])], 'workspace_id' => ['nullable', 'uuid'], 'run_id' => ['nullable', 'uuid'], 'sort' => ['nullable', Rule::in(['newest', 'views'])]]);
        $status = $request->string('status')->toString();

        $page = RunShare::query()->with(['workspace:id,name', 'run:id,workflow_id,status', 'creator:id,name,email'])
            ->when($request->filled('workspace_id'), fn (Builder $query): Builder => $query->where('workspace_id', $request->string('workspace_id')->toString()))
            ->when($request->filled('run_id'), fn (Builder $query): Builder => $query->where('run_id', $request->string('run_id')->toString()))
            ->when($status === 'active', fn (Builder $query): Builder => $query->whereNull('revoked_at')->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now())))
            ->when($status === 'revoked', fn (Builder $query): Builder => $query->whereNotNull('revoked_at'))
            ->when($status === 'expired', fn (Builder $query): Builder => $query->whereNull('revoked_at')->where('expires_at', '<=', now()))
            ->when($request->string('sort')->toString() === 'views', fn (Builder $query): Builder => $query->orderByDesc('view_count'))
            ->latest()->paginate($request->perPage(50));
        $names = Workflow::withTrashed()->whereKey($page->getCollection()->pluck('run.workflow_id')->filter()->unique()->all())->pluck('name', 'id');

        return ApiResponse::success(['data' => $page->getCollection()->map(fn (RunShare $share): array => [
            ...$share->only(['id', 'run_id', 'show_input', 'show_output', 'show_steps', 'view_count', 'last_viewed_at', 'expires_at', 'revoked_at', 'created_at']),
            'workspace' => $share->workspace?->only(['id', 'name']),
            'workflow' => $share->run->workflow_id === null ? null : $names->get($share->run->workflow_id),
            'creator' => $share->creator?->only(['id', 'name', 'email']),
        ])->all(), 'total' => $page->total()]);
    }

    /** Take a link down at once. */
    public function destroy(ReasonRequest $request, RunShare $share): Response
    {
        if ($share->revoked_at === null) {
            $share->forceFill(['revoked_at' => now()])->save();
            $this->audit->record($request->admin(), 'runs.share.revoked', $share, null, ['run_id' => $share->run_id], $request->reason());
        }

        return ApiResponse::noContent();
    }
}
