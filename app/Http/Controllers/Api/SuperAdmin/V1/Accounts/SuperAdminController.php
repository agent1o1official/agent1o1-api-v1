<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Accounts;

use App\Enums\Admin\SuperAdminRole;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\StoreSuperAdminRequest;
use App\Http\Requests\Admin\UpdateSuperAdminRequest;
use App\Http\Resources\Admin\SuperAdminResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Accounts\SuperAdminAccounts;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** List, show, make and change super admin accounts; owners only. */
final readonly class SuperAdminController
{
    public function __construct(private SuperAdminAccounts $accounts) {}

    /** List them, by name or email, role, or switched off. */
    public function index(AdminRequest $request): JsonResponse
    {
        $search = $request->string('q')->toString();
        $accounts = SuperAdmin::query()
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $inner): Builder => $inner->whereLike('email', '%'.addcslashes($search, '\\%_').'%')->orWhereLike('name', '%'.addcslashes($search, '\\%_').'%')))
            ->when($request->filled('role'), fn (Builder $query): Builder => $query->where('role', $request->string('role')->toString()))
            ->when($request->boolean('disabled'), fn (Builder $query): Builder => $query->whereNotNull('disabled_at'))->oldest()
            ->paginate($request->perPage());

        return ApiResponse::paginated(SuperAdminResource::collection($accounts));
    }

    /** Show one. */
    public function show(SuperAdmin $account): JsonResponse
    {
        return ApiResponse::success(SuperAdminResource::make($account)->resolve());
    }

    /** Make one, with a temporary password shown once. */
    public function store(StoreSuperAdminRequest $request): JsonResponse
    {
        $result = $this->accounts->create($request->admin(), [
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'role' => $request->enum('role', SuperAdminRole::class) ?? SuperAdminRole::Viewer,
            'allowed_ips' => $request->filled('allowed_ips') ? Cast::strings($request->array('allowed_ips')) : null,
        ], $request->reason());

        return ApiResponse::created(['admin' => SuperAdminResource::make($result['admin'])->resolve(), 'temporary_password' => $result['temporary_password']], 'Account created. Share the temporary password through a secure channel.');
    }

    /** Rename one or change its allowed addresses. */
    public function update(UpdateSuperAdminRequest $request, SuperAdmin $account): JsonResponse
    {
        return ApiResponse::success(SuperAdminResource::make($this->accounts->update($request->admin(), $account, $request->changes()))->resolve(), 'Account updated.');
    }
}
