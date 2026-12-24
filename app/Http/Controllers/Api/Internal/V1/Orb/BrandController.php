<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Orb\Brand\OrbBrand;
use Illuminate\Http\JsonResponse;

/** Give the apps the assistant's name and look before anyone signs in, so a rename needs no new frontend. */
final class BrandController extends Controller
{
    /** Show it, cached for a few minutes. */
    public function show(): JsonResponse
    {
        return ApiResponse::success(['brand' => OrbBrand::toArray()])->setPublic()->setMaxAge(300);
    }
}
