<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\LogOut;
use App\Http\Controllers\Controller;
use App\Http\Responses\Auth\AuthResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

/** Sign people out of one session. */
final class LogoutController extends Controller
{
    /** End the current session. */
    public function store(#[CurrentUser] User $user, LogOut $logOut): Response
    {
        $logOut->handle($user);

        return AuthResponse::signedOut();
    }
}
