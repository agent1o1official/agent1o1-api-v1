<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\IssuedTokens;
use App\Services\Auth\Tokens\TokenIssuer;
use Illuminate\Validation\ValidationException;

/** Swap a refresh token for new tokens. */
final readonly class RefreshTokens
{
    public function __construct(
        private TokenIssuer $tokens,
    ) {}

    /**
     * Issue new tokens; the old refresh token stops working.
     *
     * @throws ValidationException
     */
    public function handle(string $refreshToken): IssuedTokens
    {
        return $this->tokens->forRefreshToken($refreshToken);
    }
}
