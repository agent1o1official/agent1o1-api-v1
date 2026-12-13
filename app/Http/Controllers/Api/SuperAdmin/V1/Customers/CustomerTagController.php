<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\CustomerTagsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Customers\CustomerAnnotations;
use App\Services\Admin\Customers\CustomerSubjects;
use Illuminate\Http\JsonResponse;

/** Set a customer's tags. */
final readonly class CustomerTagController
{
    public function __construct(private CustomerAnnotations $annotations) {}

    /** Make them exactly the ones given. */
    public function update(CustomerTagsRequest $request, string $type, string $id): JsonResponse
    {
        return ApiResponse::success(['tags' => $this->annotations->syncTags($request->admin(), $this->subject($request, $type, $id), $request->tags())]);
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
