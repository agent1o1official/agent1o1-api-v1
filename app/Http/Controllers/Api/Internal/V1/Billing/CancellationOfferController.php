<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\AcceptCancellationOffer;
use App\Enums\Billing\CancellationOffer;
use App\Enums\Billing\CancellationReason;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\AcceptCancellationOfferRequest;
use App\Http\Resources\Billing\SubscriptionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Take offers made to keep cancelling subscribers. */
final class CancellationOfferController extends Controller
{
    /** Accept the discount or help offered instead of cancelling. */
    public function store(AcceptCancellationOfferRequest $request, Workspace $workspace, #[CurrentUser] User $user, AcceptCancellationOffer $acceptCancellationOffer): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        $offer = $request->enum('offer', CancellationOffer::class) ?? CancellationOffer::Help;
        $record = $acceptCancellationOffer->handle(
            $workspace,
            $user,
            $offer,
            $request->enum('reason', CancellationReason::class) ?? CancellationReason::Other,
            $request->filled('comment') ? $request->string('comment')->toString() : null,
        );

        return ApiResponse::success([
            'outcome' => $record->outcome->value,
            'percent_off' => $record->discount_percent,
            'months' => $record->discount_months,
            'subscription' => SubscriptionResource::make($workspace->liveSubscription()?->load('plan')),
        ], $offer === CancellationOffer::Discount ? 'Discount applied.' : 'Help requested.');
    }
}
