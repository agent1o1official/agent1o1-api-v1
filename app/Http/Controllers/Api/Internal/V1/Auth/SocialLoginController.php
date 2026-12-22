<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\SignInWithProvider;
use App\Data\Auth\ProviderUser;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Auth\SocialSignInState;
use App\Services\Auth\Tokens\TokenIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Throwable;

/**
 * Sign in with Google or GitHub.
 *
 * The callback lands on the frontend with a one-time code, never with tokens in the URL.
 */
final class SocialLoginController extends Controller
{
    /** Get the provider's sign-in page address. */
    public function create(Request $request, string $provider): JsonResponse
    {
        $cookie = $request->cookie(SocialSignInState::COOKIE);
        // One state per browser, so starting sign-in in a second tab doesn't strand the first.
        $state = is_string($cookie) && preg_match('/^[A-Za-z0-9]{40}$/', $cookie) === 1 ? $cookie : Str::random(40);

        return ApiResponse::success(['url' => $this->driver($provider)->with(['state' => $state])->redirect()->getTargetUrl()])
            ->withCookie(cookie(name: SocialSignInState::COOKIE, value: $state, minutes: SocialSignInState::MINUTES, secure: true, httpOnly: true, sameSite: 'none'));
    }

    /** Finish the provider's sign-in and send the frontend a one-time code. */
    public function store(Request $request, string $provider, SignInWithProvider $signInWithProvider, TokenIssuer $tokens, SocialSignInState $signInState): RedirectResponse
    {
        try {
            $socialUser = $this->driver($provider)->user();

            $user = $signInWithProvider->handle(new ProviderUser(
                provider: $provider,
                id: (string) $socialUser->getId(),
                email: (string) $socialUser->getEmail(),
                name: $socialUser->getName() ?? $socialUser->getNickname() ?? (string) $socialUser->getEmail(),
                avatar: $socialUser->getAvatar(),
            ));
        } catch (Throwable $e) {
            report($e);

            return $this->toFrontend(['error' => 'Sign-in failed. Please try again.']);
        }

        $code = $tokens->mintCode($user);
        $signInState->bind($code, $request->string('state')->toString());

        return $this->toFrontend(['code' => $code]);
    }

    /** Get the provider's driver, without a session. */
    private function driver(string $provider): AbstractProvider
    {
        /** @var AbstractProvider $driver */
        $driver = Socialite::driver($provider);

        return $driver->stateless();
    }

    /**
     * Send the person to the frontend's callback page.
     *
     * @param  array<string, string>  $query
     */
    private function toFrontend(array $query): RedirectResponse
    {
        return redirect()->away(config()->string('app.frontend_url').'/oauth/callback?'.http_build_query($query));
    }
}
