<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\SuperAdminSessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\SuperAdminToken;
use App\Services\Admin\Auth\SuperAdminSignIn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** List and end the signed-in super admin's sessions. */
final readonly class SessionController
{
    public function __construct(private SuperAdminSignIn $signIn) {}

    /** List the live ones. */
    public function index(AdminRequest $request): JsonResponse
    {
        $sessions = $request->admin()->tokens()->where('scope', SuperAdminToken::SCOPE_FULL)->whereNull('revoked_at')->where('absolute_expires_at', '>', now())->latest()->get();

        return ApiResponse::success(['sessions' => SuperAdminSessionResource::collection($sessions)]);
    }

    /** End one. */
    public function destroy(AdminRequest $request, string $token): Response
    {
        $this->signIn->revokeSession($request->admin(), $token);

        return ApiResponse::noContent();
    }
}
