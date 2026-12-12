<?php

declare(strict_types=1);

namespace App\Services\Auth\Tokens;

use App\Data\Auth\Caller;
use App\Data\Auth\IssuedTokens;
use App\Models\Auth\User;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;

/**
 * Issue tokens through Passport's password, refresh token and one-time code grants.
 *
 * It calls the OAuth server directly instead of posting to /oauth/token, so no
 * second HTTP request runs and the caller's database transaction is shared.
 */
final readonly class TokenIssuer
{
    public function __construct(
        private AuthorizationServer $server,
    ) {}

    /**
     * Issue tokens for an email and password.
     *
     * @throws ValidationException
     */
    public function forPassword(string $email, string $password): IssuedTokens
    {
        return $this->issue([
            'grant_type' => 'password',
            'username' => $email,
            'password' => $password,
        ], 'email', 'These credentials do not match our records.');
    }

    /**
     * Issue tokens for a user who has already proven who they are, such as by 2FA.
     *
     * @throws ValidationException
     */
    public function forUser(User $user): IssuedTokens
    {
        return $this->forCode($this->mintCode($user));
    }

    /** Make a code that signs the user in once, within a minute. */
    public function mintCode(User $user): string
    {
        $code = Str::random(64);

        Cache::put(OneTimeCodeGrant::cacheKey($code), $user->getKey(), now()->addMinute());

        return $code;
    }

    /**
     * Swap a one-time code for tokens.
     *
     * @throws ValidationException
     */
    public function forCode(string $code): IssuedTokens
    {
        return $this->issue([
            'grant_type' => 'one_time_code',
            'code' => $code,
        ], 'code', 'This sign-in link has expired. Please try again.');
    }

    /**
     * Swap a refresh token for new tokens.
     *
     * @throws ValidationException
     */
    public function forRefreshToken(string $refreshToken): IssuedTokens
    {
        return $this->issue([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ], 'refresh_token', 'This refresh token is invalid or has expired.');
    }

    /**
     * Run a grant with the first-party password client.
     *
     * @param  array<string, string>  $parameters
     *
     * @throws ValidationException
     */
    private function issue(array $parameters, string $field, string $failureMessage): IssuedTokens
    {
        $request = new ServerRequest('POST', '/oauth/token')->withParsedBody([
            ...$parameters,
            'client_id' => config()->string('passport.password_client_id'),
            'client_secret' => config()->string('passport.password_client_secret'),
            'scope' => '',
        ]);

        try {
            $response = $this->server->respondToAccessTokenRequest($request, new Response);
        } catch (OAuthServerException) {
            throw ValidationException::withMessages([$field => $failureMessage]);
        }

        /** @var array{access_token: string, refresh_token: string, expires_in: int, token_type: string} $payload */
        $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        $this->stampDevice($payload['access_token']);

        return new IssuedTokens(
            accessToken: $payload['access_token'],
            refreshToken: $payload['refresh_token'],
            expiresIn: $payload['expires_in'],
            tokenType: $payload['token_type'],
        );
    }

    /**
     * Note which address and device the new session belongs to, for the sessions list.
     *
     * The token's id is read from the JWT's own jti claim, so a concurrent sign-in can't be labelled by mistake.
     */
    private function stampDevice(string $accessToken): void
    {
        $segments = explode('.', $accessToken);
        $claims = count($segments) === 3 ? json_decode((string) base64_decode(strtr($segments[1], '-_', '+/'), true), true) : null;

        if (! is_array($claims) || ! is_string($claims['jti'] ?? null)) {
            return;
        }

        $caller = Caller::current();

        Passport::token()->newQuery()->whereKey($claims['jti'])->update([
            'ip_address' => $caller->ipAddress,
            'user_agent' => $caller->userAgent,
            'last_used_at' => now(),
        ]);
    }
}
