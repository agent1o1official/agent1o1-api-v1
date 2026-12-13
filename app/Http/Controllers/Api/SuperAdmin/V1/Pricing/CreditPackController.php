<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\CreditPackRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\CreditPackDefinition;
use App\Services\Admin\Pricing\PackCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List, make, change and retire credit packs. */
final readonly class CreditPackController
{
    public function __construct(private PackCatalog $packs) {}

    /** List them. */
    public function index(): JsonResponse
    {
        return ApiResponse::success(CreditPackDefinition::query()->orderBy('sort_order')->orderBy('credits')->get()->toArray());
    }

    /** Make one. */
    public function store(CreditPackRequest $request): JsonResponse
    {
        return ApiResponse::created($this->packs->create($request->admin(), $request->details())->toArray());
    }

    /** Change one. */
    public function update(CreditPackRequest $request, CreditPackDefinition $pack): JsonResponse
    {
        return ApiResponse::success($this->packs->update($request->admin(), $pack, $request->details())->toArray());
    }

    /** Take one off sale. */
    public function destroy(AdminRequest $request, CreditPackDefinition $pack): Response
    {
        $this->packs->retire($request->admin(), $pack);

        return ApiResponse::noContent();
    }
}
