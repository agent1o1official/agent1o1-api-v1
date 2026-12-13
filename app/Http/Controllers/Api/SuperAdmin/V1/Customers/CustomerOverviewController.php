<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Customers\CustomerOverview;
use App\Services\Admin\Customers\CustomerSubjects;
use Illuminate\Http\JsonResponse;

/** Show a customer page's header in one read. */
final readonly class CustomerOverviewController
{
    public function __construct(private CustomerOverview $overview) {}

    /** Show it. */
    public function show(AdminRequest $request, string $type, string $id): JsonResponse
    {
        return ApiResponse::success($this->overview->for($request->admin(), $this->subject($request, $type, $id)));
    }

    /**
     * Find the record a route names, refusing a kind the super admin may not see.
     *
     * @throws AdminRefused
     */
    private function subject(AdminRequest $request, string $type, string $id): User|Workspace
    {
        if (! $request->admin()->hasAbility(CustomerSubjects::viewAbility($type))) {
            throw new AdminRefused('This action is unauthorized.');
        }

        return $type === CustomerSubjects::USER ? User::query()->findOrFail($id) : Workspace::query()->findOrFail($id);
    }
}
