<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\RevokeSession;
use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\SessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Laravel\Passport\Passport;

/** Show and end the signed-in user's sessions. */
final class SessionController extends Controller
{
    /** List the sessions that are still signed in, newest first. */
    public function index(#[CurrentUser] User $user): JsonResponse
    {
        $sessions = $user->tokens()
            ->where('revoked', false)
            ->where(fn (Builder $query): Builder => $query
                ->where('expires_at', '>', now())
                // An idle session outlives its access token for as long as its refresh token can renew it.
                ->orWhereIn('id', Passport::refreshToken()->newQuery()->where('revoked', false)->where('expires_at', '>', now())->select('access_token_id')))
            ->with('client')
            ->latest()
            ->get();

        return ApiResponse::success(['sessions' => SessionResource::collection($sessions)]);
    }

    /** Sign one session out. */
    public function destroy(#[CurrentUser] User $user, string $tokenId, RevokeSession $revokeSession): Response
    {
        $revokeSession->handle($user, $tokenId);

        return ApiResponse::noContent();
    }
}
