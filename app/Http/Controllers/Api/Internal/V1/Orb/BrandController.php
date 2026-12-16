<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Give the apps the assistant's name and look before anyone signs in, so a rename needs no new frontend. */
final class BrandController extends Controller
{
    /** Show it, cached for a few minutes. */
    public function show(): JsonResponse
    {
        return ApiResponse::success(['brand' => [
            'name' => config()->string('orb.name'),
            ...config()->array('orb.brand'),
        ]])->setPublic()->setMaxAge(300);
    }
}
