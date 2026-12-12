<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\LogIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Responses\Auth\AuthResponse;
use Illuminate\Http\JsonResponse;

/** Sign people in. */
final class LoginController extends Controller
{
    /** Sign in with an email and password. */
    public function store(LoginRequest $request, LogIn $logIn): JsonResponse
    {
        return AuthResponse::signedIn(
            $logIn->handle($request->string('email')->toString(), $request->string('password')->toString()),
            'Logged in successfully.',
        );
    }
}
