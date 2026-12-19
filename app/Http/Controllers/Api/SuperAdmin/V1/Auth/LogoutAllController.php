<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Auth\SuperAdminSignIn;
use Illuminate\Http\Response;

/** End every session of the signed-in super admin. */
final readonly class LogoutAllController
{
    public function __construct(private SuperAdminSignIn $signIn) {}

    /** Sign out everywhere. */
    public function store(AdminRequest $request): Response
    {
        $this->signIn->logoutAll($request->admin());

        return ApiResponse::noContent();
    }
}
