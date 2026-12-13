<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Customers;

use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Customers\CustomerSubjects;
use App\Services\Admin\Customers\CustomerTimeline;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;

/** Show a page of a customer's timeline. */
final readonly class CustomerTimelineController
{
    public function __construct(private CustomerTimeline $timeline) {}

    /** Show a page. */
    public function index(AdminRequest $request, string $type, string $id): JsonResponse
    {
        $request->validate(['before' => ['nullable', 'date'], 'types' => ['nullable', 'array'], 'types.*' => ['string'], 'limit' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return ApiResponse::success($this->timeline->page($request->admin(), $this->subject($request, $type, $id), $request->date('before'), Cast::strings($request->array('types')), $request->integer('limit', 25)));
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
