<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Responses\Auth\AuthResponse;
use Illuminate\Http\JsonResponse;

/** Create accounts. */
final class RegisterController extends Controller
{
    /** Create an account and sign it in. */
    public function store(RegisterRequest $request, RegisterUser $registerUser): JsonResponse
    {
        return AuthResponse::signedIn($registerUser->handle($request->toData()), 'Registered successfully.', 201);
    }
}
