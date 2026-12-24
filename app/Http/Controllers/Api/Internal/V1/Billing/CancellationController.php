<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Enums\Billing\CancellationReason;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\CancellationOffers;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show the cancellation dialog. */
final class CancellationController extends Controller
{
    /** List the reasons someone can give, each with what they'd be offered. */
    public function show(Workspace $workspace, CancellationOffers $offers): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        $subscription = $workspace->liveSubscription();

        if (! $subscription instanceof Subscription) {
            return ApiResponse::notFound('This workspace has no subscription to cancel.');
        }

        return ApiResponse::success([
            'ends_at' => $subscription->current_period_ends_at,
            'reasons' => array_map(fn (CancellationReason $reason): array => [
                'value' => $reason->value,
                'label' => $reason->label(),
                'comment_prompt' => $reason->commentPrompt(),
                'offer' => $offers->offerFor($workspace, $reason)?->toArray(),
            ], CancellationReason::cases()),
        ]);
    }
}
