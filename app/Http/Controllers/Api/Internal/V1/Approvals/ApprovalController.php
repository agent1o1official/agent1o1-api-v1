<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Approvals;

use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Approvals\IndexApprovalsRequest;
use App\Http\Resources\Approvals\ApprovalResource;
use App\Http\Responses\ApiResponse;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Runs\RunOwners;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List and show a workspace's approvals. */
final class ApprovalController extends Controller
{
    /** Create a new controller instance. */
    public function __construct(private readonly RunOwners $owners) {}

    /** List them, pending by default and oldest first, since the longest-blocked work is the one to unblock. */
    public function index(IndexApprovalsRequest $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);

        $status = $request->enum('status', ApprovalStatus::class) ?? ApprovalStatus::Pending;

        $approvals = Approval::query()
            ->where('workspace_id', $workspace->id)
            ->visibleTo($user, $workspace)
            ->where('status', $status)
            ->when($request->string('source')->toString(), fn (Builder $query, string $source): Builder => $query->where('source', $source))
            ->when($request->string('run_id')->toString(), fn (Builder $query, string $runId): Builder => $query->where('run_id', $runId))
            ->when($status === ApprovalStatus::Pending, fn (Builder $query): Builder => $query->oldest('requested_at'), fn (Builder $query): Builder => $query->latest('requested_at'))
            ->with('run')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();
        $this->name($approvals->items());

        return ApiResponse::paginated(ApprovalResource::collection($approvals));
    }

    /** Show one. */
    public function show(Workspace $workspace, Approval $approval, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunView]);
        abort_if($approval->workspace_id !== $workspace->id || ! $approval->isVisibleTo($user), 404);

        $this->name([$approval->load('run')]);

        return ApiResponse::success(['approval' => ApprovalResource::make($approval)]);
    }

    /**
     * Give each approval the name of the workflow that is waiting, for the resource.
     *
     * @param  array<int, Approval>  $approvals
     */
    private function name(array $approvals): void
    {
        $owners = $this->owners->of(array_filter(array_map(fn (Approval $approval): ?Run => $approval->run, $approvals)));

        foreach ($approvals as $approval) {
            $approval->setAttribute('workflow_name', $owners[$approval->run_id ?? '']['workflow_name'] ?? null);
        }
    }
}
