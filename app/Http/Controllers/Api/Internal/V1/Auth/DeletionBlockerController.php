<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Services\Auth\AccountDeletion;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Say up front what the delete-account dialog needs: the owned workspaces in the way, and whether the password is asked for. */
final class DeletionBlockerController extends Controller
{
    /** Show them. */
    public function index(#[CurrentUser] User $user, AccountDeletion $deletion): JsonResponse
    {
        return ApiResponse::success(['workspaces' => $deletion->blockers($user), 'requires_password' => $deletion->requiresPassword($user)]);
    }
}
