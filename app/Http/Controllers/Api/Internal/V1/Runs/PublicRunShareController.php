<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runs;

use App\Actions\Runs\CountRunShareView;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Runs\RunShare;
use App\Services\Runs\RunSharePresenter;
use App\Services\Runs\RunShares;
use Illuminate\Http\JsonResponse;

/** Show a shared run at its public link; the token is the only key. */
final class PublicRunShareController extends Controller
{
    /** Show the run as the link shows it, counted as a view. */
    public function show(string $token, RunShares $shares, RunSharePresenter $presenter, CountRunShareView $countView): JsonResponse
    {
        $share = $shares->findActive($token);

        abort_if(! $share instanceof RunShare, 404);

        $countView->handle($share);

        return ApiResponse::success(['run' => $presenter->present($share)]);
    }
}
