<?php

declare(strict_types=1);

namespace App\Http\Resources\Auth;

use App\Models\Auth\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Token;

/** @mixin Token */
final class SessionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'client_name' => $this->whenLoaded('client', fn (): ?string => $this->client?->name),
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'last_used_at' => $this->lastUsedAt(),
            'is_current' => $this->id === $this->currentTokenId($request),
            'expires_at' => $this->expires_at,
            'created_at' => $this->created_at,
        ];
    }

    /** Get the id of the session making this request. */
    private function currentTokenId(Request $request): ?string
    {
        $user = $request->user();
        $token = $user instanceof User ? $user->token() : null;

        return $token instanceof AccessToken ? $token->oauth_access_token_id : null;
    }

    /** Get when the session was last used: Passport's token doesn't cast the column we added. */
    private function lastUsedAt(): ?CarbonImmutable
    {
        $lastUsedAt = $this->getAttribute('last_used_at');

        return is_string($lastUsedAt) ? CarbonImmutable::parse($lastUsedAt) : null;
    }
}
