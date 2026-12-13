<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Auth\SuperAdminSignIn;
use Illuminate\Http\Response;

/** End the current session. */
final readonly class LogoutController
{
    public function __construct(private SuperAdminSignIn $signIn) {}

    /** Sign out. */
    public function store(AdminRequest $request): Response
    {
        $this->signIn->logout($request->admin(), $request->adminToken());

        return ApiResponse::noContent();
    }
}
