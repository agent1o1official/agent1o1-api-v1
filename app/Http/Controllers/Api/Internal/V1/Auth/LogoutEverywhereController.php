<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\LogOutEverywhere;
use App\Http\Controllers\Controller;
use App\Http\Responses\Auth\AuthResponse;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

/** Sign people out of every session. */
final class LogoutEverywhereController extends Controller
{
    /** End every session. */
    public function store(#[CurrentUser] User $user, LogOutEverywhere $logOutEverywhere): Response
    {
        $logOutEverywhere->handle($user);

        return AuthResponse::signedOut();
    }
}
