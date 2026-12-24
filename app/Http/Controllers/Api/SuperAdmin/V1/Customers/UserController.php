<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\CustomerUserResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdminAccountTag;
use App\Models\Auth\User;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Customers\CustomerAnnotations;
use App\Services\Admin\Customers\CustomerSubjects;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/** List and show users. */
final readonly class UserController
{
    public function __construct(private AdminAudit $audit, private CustomerAnnotations $annotations) {}

    /** List users, by search, status or tag. */
    public function index(AdminRequest $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(['active', 'suspended', 'unverified'])], 'sort' => ['nullable', Rule::in(['created_at', '-created_at', 'name', '-name', 'email', '-email'])], 'tag' => ['nullable', 'string', 'max:24']]);
        $sort = $request->string('sort', '-created_at')->toString();
        $search = $request->string('q')->toString();
        $status = $request->string('status')->toString();
        $users = User::query()->withCount('workspaces')
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $inner): Builder => $inner->whereLike('email', '%'.addcslashes($search, '\\%_').'%')->orWhereLike('name', '%'.addcslashes($search, '\\%_').'%')))
            ->when($request->filled('tag'), fn (Builder $query): Builder => $query->whereIn('id', SuperAdminAccountTag::query()->where('subject_type', CustomerSubjects::USER)->where('tag', mb_strtolower($request->string('tag')->toString()))->select('subject_id')))
            ->when($status === 'suspended', fn (Builder $query): Builder => $query->whereNotNull('suspended_at'))
            ->when($status === 'active', fn (Builder $query): Builder => $query->whereNull('suspended_at'))
            ->when($status === 'unverified', fn (Builder $query): Builder => $query->whereNull('email_verified_at'))
            ->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')->orderBy('id')
            ->paginate($request->perPage());
        $tags = $this->annotations->tagsFor(CustomerSubjects::USER, $users->getCollection()->modelKeys());
        foreach ($users->getCollection() as $user) {
            $user->setAttribute('account_tags', $tags[$user->id] ?? []);
        }

        return ApiResponse::paginated(CustomerUserResource::collection($users));
    }

    /** Show one, with their workspaces; the look is audited. */
    public function show(AdminRequest $request, User $user): JsonResponse
    {
        $user->loadCount('workspaces')->load('workspaces')->setAttribute('account_tags', $this->annotations->tags($user));
        $this->audit->record($request->admin(), 'users.viewed', $user);

        return ApiResponse::success(CustomerUserResource::make($user)->resolve($request));
    }
}
