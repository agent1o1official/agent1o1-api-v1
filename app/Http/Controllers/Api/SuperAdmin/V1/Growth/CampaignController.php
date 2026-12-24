<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\CampaignRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\BroadcastCampaign;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, show, write and delete broadcast campaigns. */
final readonly class CampaignController
{
    public function __construct(private AdminAudit $audit) {}

    /** List them, newest first. */
    public function index(AdminRequest $request): JsonResponse
    {
        $page = BroadcastCampaign::query()->latest()->paginate($request->perPage());

        return ApiResponse::success(['data' => array_values(array_map(fn (BroadcastCampaign $campaign): array => $campaign->toArray(), $page->items())), 'total' => $page->total()]);
    }

    /** Show one. */
    public function show(BroadcastCampaign $campaign): JsonResponse
    {
        return ApiResponse::success($campaign->toArray());
    }

    /** Write a draft. */
    public function store(CampaignRequest $request): JsonResponse
    {
        $campaign = BroadcastCampaign::query()->create([...$request->details(), 'status' => 'draft', 'created_by' => $request->admin()->id]);
        $this->audit->record($request->admin(), 'broadcasts.created', $campaign, null, ['name' => $campaign->getAttribute('name')]);

        return ApiResponse::created($campaign->toArray());
    }

    /**
     * Change a draft.
     *
     * @throws AdminRefused
     */
    public function update(CampaignRequest $request, BroadcastCampaign $campaign): JsonResponse
    {
        if ($campaign->status !== 'draft') {
            throw new AdminRefused('Only a draft can be changed.', 409);
        }

        $original = $campaign->getAttributes();
        $campaign->update($request->details());
        $this->audit->recordChanges($request->admin(), 'broadcasts.updated', $campaign, $original);

        return ApiResponse::success($campaign->toArray());
    }

    /**
     * Delete a draft, or cancel a scheduled one.
     *
     * @throws AdminRefused
     */
    public function destroy(AdminRequest $request, BroadcastCampaign $campaign): Response
    {
        if (! in_array($campaign->status, ['draft', 'scheduled'], true)) {
            throw new AdminRefused('A campaign that started sending can\'t be deleted.', 409);
        }

        $this->audit->record($request->admin(), 'broadcasts.deleted', $campaign, $campaign->only(['name', 'status']));
        $campaign->delete();

        return ApiResponse::noContent();
    }
}
