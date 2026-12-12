<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\AuthEventResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Show an account its own security log. */
final class AuthEventController extends Controller
{
    /** List the account's security events, newest first. */
    public function index(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $events = $user->authEvents()
            ->latest()
            ->orderByDesc('id')
            ->paginate(perPage: min(max($request->integer('per_page', 20), 1), 100));

        return ApiResponse::paginated(AuthEventResource::collection($events));
    }
}
