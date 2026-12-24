<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Data\Auth\IssuedTokens;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show the access token; the refresh token goes in a cookie instead.
 *
 * @property IssuedTokens $resource
 */
final class TokensResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token_type' => $this->resource->tokenType,
            'expires_in' => $this->resource->expiresIn,
            'access_token' => $this->resource->accessToken,
        ];
    }
}
