<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\CheckoutCreditPack;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\CheckoutCreditPackRequest;
use App\Http\Resources\Billing\CreditPackResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Start credit pack checkouts. */
final class CreditPackCheckoutController extends Controller
{
    /** Open a checkout for a pack. */
    public function store(CheckoutCreditPackRequest $request, Workspace $workspace, #[CurrentUser] User $user, CheckoutCreditPack $checkoutCreditPack): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        [$pack, $session] = $checkoutCreditPack->handle($workspace, $request->string('pack_key')->toString(), $user, $request->enum('gateway', PaymentGateway::class));

        return ApiResponse::created([
            'credit_pack' => CreditPackResource::make($pack),
            'checkout' => $session->toArray(),
            'checkout_url' => $session->url,
        ], 'Checkout session created.');
    }
}
