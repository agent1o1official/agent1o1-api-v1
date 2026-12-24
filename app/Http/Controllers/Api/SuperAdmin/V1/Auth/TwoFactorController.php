<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Auth;

use App\Exceptions\Admin\AdminRefused;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Requests\Admin\TwoFactorCodeRequest;
use App\Http\Responses\ApiResponse;
use App\Services\Admin\Auth\SuperAdminSignIn;
use Illuminate\Http\JsonResponse;

/** Set up two-factor sign-in: start it, then confirm it with a code. */
final readonly class TwoFactorController
{
    public function __construct(private SuperAdminSignIn $signIn) {}

    /**
     * Start setup.
     *
     * @throws AdminRefused
     */
    public function store(AdminRequest $request): JsonResponse
    {
        $admin = $request->admin();

        if ($admin->hasTwoFactorEnabled()) {
            throw new AdminRefused('Two-factor authentication is already enabled. Ask an owner to reset it.', 409);
        }

        return ApiResponse::success($this->signIn->enableTwoFactor($admin), 'Add the secret to your authenticator app, then confirm with a code.');
    }

    /** Confirm setup. */
    public function update(TwoFactorCodeRequest $request): JsonResponse
    {
        return ApiResponse::success(['recovery_codes' => $this->signIn->confirmTwoFactor($request->admin(), $request->string('code')->toString())], 'Two-factor authentication is on. Save these recovery codes, then sign in again.');
    }
}
