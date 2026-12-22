<?php

declare(strict_types=1);

namespace App\Services\Auth\Tokens;

use DateInterval;
use Illuminate\Support\Facades\Cache;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AbstractGrant;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Swap a one-time code for tokens, for sign-ins that have no password to give.
 *
 * TokenIssuer mints the code once 2FA or a social provider has proven who the
 * user is; it lives for a minute and works once.
 */
final class OneTimeCodeGrant extends AbstractGrant
{
    /** Get the grant's name. */
    public function getIdentifier(): string
    {
        return 'one_time_code';
    }

    /** Issue an access and refresh token for the user the code was minted for. */
    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        DateInterval $accessTokenTTL,
    ): ResponseTypeInterface {
        $client = $this->validateClient($request);
        $scopes = $this->validateScopes($this->getRequestParameter('scope', $request, $this->defaultScope));
        $userId = $this->validateCode($request);

        $finalizedScopes = $this->scopeRepository->finalizeScopes($scopes, $this->getIdentifier(), $client, $userId);

        $accessToken = $this->issueAccessToken($accessTokenTTL, $client, $userId, $finalizedScopes);
        $responseType->setAccessToken($accessToken);

        $refreshToken = $this->issueRefreshToken($accessToken);

        if ($refreshToken instanceof RefreshTokenEntityInterface) {
            $responseType->setRefreshToken($refreshToken);
        }

        return $responseType;
    }

    /** Get the cache key a code is kept under. */
    public static function cacheKey(string $code): string
    {
        return 'one-time-code:'.hash('sha256', $code);
    }

    /** Let any client that may use the password grant use this one too. */
    protected function supportsGrantType(ClientEntityInterface $client, string $grantType): bool
    {
        return parent::supportsGrantType($client, 'password');
    }

    /**
     * Use up the code and get the user it was minted for.
     *
     * @throws OAuthServerException
     */
    private function validateCode(ServerRequestInterface $request): string
    {
        $code = $this->getRequestParameter('code', $request);

        if (! is_string($code)) {
            throw OAuthServerException::invalidRequest('code');
        }

        $userId = Cache::pull(self::cacheKey($code));

        // Pulling reads then deletes, so the atomic add is what stops two requests both using the code.
        if (! is_string($userId) || $userId === '' || ! Cache::add(self::cacheKey($code).':used', true, now()->addMinutes(2))) {
            throw OAuthServerException::invalidGrant('This sign-in code has expired.');
        }

        return $userId;
    }
}
