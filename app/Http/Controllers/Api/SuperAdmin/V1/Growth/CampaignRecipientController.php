<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Growth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\BroadcastCampaign;
use App\Models\Admin\BroadcastRecipient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** List who a campaign went to, and how each send went. */
final readonly class CampaignRecipientController
{
    /** List them, failures first when filtered by status. */
    public function index(AdminRequest $request, BroadcastCampaign $campaign): JsonResponse
    {
        $recipients = BroadcastRecipient::query()->with('user:id,name,email')->where('campaign_id', $campaign->id)
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')->toString()))
            ->latest('updated_at')->paginate($request->perPage(50));

        return ApiResponse::success(['data' => $recipients->items(), 'total' => $recipients->total(), 'counts' => BroadcastRecipient::query()->where('campaign_id', $campaign->id)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')]);
    }
}
