<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runs;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\RunShare;
use App\Services\Runs\RunSharePresenter;
use App\Services\Runs\RunShares;
use Illuminate\Http\JsonResponse;

/** Describe a shared run for its preview card, without counting a view. */
final class PublicRunShareMetaController extends Controller
{
    /** Show the card. */
    public function show(string $token, RunShares $shares, RunSharePresenter $presenter): JsonResponse
    {
        $share = $shares->findActive($token);

        abort_if(! $share instanceof RunShare, 404);

        return ApiResponse::success(['meta' => $presenter->meta($share)]);
    }
}
