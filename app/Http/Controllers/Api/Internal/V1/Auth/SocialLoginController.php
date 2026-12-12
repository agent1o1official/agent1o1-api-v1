<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Actions\Auth\SignInWithProvider;
use App\Data\Auth\ProviderUser;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Auth\Tokens\TokenIssuer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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
    public function create(string $provider): JsonResponse
    {
        return ApiResponse::success(['url' => $this->driver($provider)->redirect()->getTargetUrl()]);
    }

    /** Finish the provider's sign-in and send the frontend a one-time code. */
    public function store(string $provider, SignInWithProvider $signInWithProvider, TokenIssuer $tokens): RedirectResponse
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

        return $this->toFrontend(['code' => $tokens->mintCode($user)]);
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
