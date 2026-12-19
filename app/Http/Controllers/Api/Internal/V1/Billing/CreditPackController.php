<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Enums\Billing\Feature;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\CreditPackDefinition;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show the credit packs on sale. */
final class CreditPackController extends Controller
{
    /** List the packs, each marked available when the workspace's plan can buy them. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        $available = $workspace->currentPlan()?->hasFeature(Feature::CreditPacks) ?? false;

        $packs = CreditPackDefinition::query()->where('is_active', true)->orderBy('sort_order')->orderBy('credits')->get()
            ->map(fn (CreditPackDefinition $pack): array => [
                'key' => $pack->key,
                'label' => $pack->label,
                'credits' => $pack->credits,
                'price_cents' => $pack->price_cents,
                'badge' => $pack->badge,
                'available' => $available,
            ]);

        return ApiResponse::success(['packs' => $packs]);
    }
}
