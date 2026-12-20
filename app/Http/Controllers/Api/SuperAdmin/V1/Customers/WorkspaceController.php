<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\CustomerWorkspaceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdminAccountTag;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Customers\CustomerAnnotations;
use App\Services\Admin\Customers\CustomerSubjects;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** List and show workspaces. */
final readonly class WorkspaceController
{
    public function __construct(private AdminAudit $audit, private CustomerAnnotations $annotations) {}

    /** List workspaces, by search, status or tag. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['active', 'suspended'])], 'tag' => ['nullable', 'string', 'max:24']]);
        $search = $request->string('q')->toString();
        $status = $request->string('status')->toString();
        $workspaces = Workspace::query()->with('owner')->withCount('members')
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $inner): Builder => $inner->whereLike('name', '%'.addcslashes($search, '\\%_').'%')->orWhereLike('slug', '%'.addcslashes($search, '\\%_').'%')))
            ->when($request->filled('tag'), fn (Builder $query): Builder => $query->whereIn('id', SuperAdminAccountTag::query()->where('subject_type', CustomerSubjects::WORKSPACE)->where('tag', mb_strtolower($request->string('tag')->toString()))->select('subject_id')))
            ->when($status === 'suspended', fn (Builder $query): Builder => $query->whereNotNull('suspended_at'))
            ->when($status === 'active', fn (Builder $query): Builder => $query->whereNull('suspended_at'))
            ->latest()->orderBy('id')
            ->paginate($request->perPage());
        $tags = $this->annotations->tagsFor(CustomerSubjects::WORKSPACE, $workspaces->getCollection()->modelKeys());
        foreach ($workspaces->getCollection() as $workspace) {
            $workspace->setAttribute('account_tags', $tags[$workspace->id] ?? []);
        }

        return ApiResponse::paginated(CustomerWorkspaceResource::collection($workspaces));
    }

    /** Show one; the look is audited. */
    public function show(AdminRequest $request, Workspace $workspace): JsonResponse
    {
        $workspace->load('owner')->loadCount('members')->setAttribute('account_tags', $this->annotations->tags($workspace));
        $this->audit->record($request->admin(), 'workspaces.viewed', $workspace);

        return ApiResponse::success(CustomerWorkspaceResource::make($workspace)->resolve($request));
    }
}
