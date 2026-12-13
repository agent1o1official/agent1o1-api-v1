<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\StepUpRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceMember;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Customers\WorkspaceModeration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List and remove a workspace's members. */
final readonly class WorkspaceMemberController
{
    public function __construct(private AdminAudit $audit, private WorkspaceModeration $workspaces) {}

    /** List them; the look is audited. */
    public function index(AdminRequest $request, Workspace $workspace): JsonResponse
    {
        $members = $workspace->members()->with('user')->oldest()->get();
        $this->audit->record($request->admin(), 'workspaces.members_viewed', $workspace);

        return ApiResponse::success(array_values($members->map(fn (WorkspaceMember $member): array => [
            'id' => $member->id,
            'role' => $member->role->value,
            'joined_at' => $member->getAttribute('joined_at'),
            'user' => $member->user === null ? null : ['id' => $member->user->id, 'name' => $member->user->name, 'email' => $member->user->email, 'suspended_at' => $member->user->suspended_at],
        ])->all()));
    }

    /** Remove one. */
    public function destroy(StepUpRequest $request, Workspace $workspace, string $member): Response
    {
        $this->workspaces->removeMember($request->admin(), $workspace, $workspace->members()->whereKey($member)->firstOrFail(), $request->reason());

        return ApiResponse::noContent();
    }
}
