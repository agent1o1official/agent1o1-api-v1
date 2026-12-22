<?php

declare(strict_types=1);

namespace App\Services\Integrations\OAuth;

use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/** Swap OAuth codes and refresh tokens for access tokens, at an app's token URL. */
final class OAuthTokens
{
    /** Errors that mean our own OAuth app's id or secret was refused, not the account's token. */
    private const array CLIENT_ERRORS = ['invalid_client', 'unauthorized_client', 'invalid_client_id', 'bad_client_secret'];

    /**
     * Exchange the code an app sent back for tokens.
     *
     * @return array<string, mixed>
     *
     * @throws ConnectorFailed
     */
    public function exchange(Connector $connector, string $code, string $redirectUri): array
    {
        try {
            return $this->request($connector, ['code' => $code, 'redirect_uri' => $redirectUri, 'grant_type' => 'authorization_code'], 'exchange');
        } catch (ConnectionException) {
            throw new ConnectorFailed("{$connector->name} is not answering right now. Please start connecting again in a moment.");
        }
    }

    /**
     * Exchange a refresh token for new tokens.
     *
     * @return array<string, mixed>
     *
     * @throws ConnectorFailed
     * @throws ConnectionException
     */
    public function refresh(Connector $connector, string $refreshToken): array
    {
        return $this->request($connector, ['refresh_token' => $refreshToken, 'grant_type' => 'refresh_token'], 'refresh');
    }

    /**
     * Get what is stored from a token answer.
     *
     * @param  array<string, mixed>  $body
     *
     * @return array<string, mixed>
     */
    public function tokenData(array $body): array
    {
        return array_filter([
            'access_token' => $body['access_token'] ?? null,
            'refresh_token' => $body['refresh_token'] ?? null,
            'token_type' => $body['token_type'] ?? null,
            'scope' => $body['scope'] ?? null,
            'team_id' => data_get($body, 'team.id'),
            'workspace_id' => $body['workspace_id'] ?? null,
            'workspace_name' => $body['workspace_name'] ?? null,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * Get when the access token runs out, if the answer says.
     *
     * @param  array<string, mixed>  $body
     */
    public function expiresAt(array $body): ?CarbonImmutable
    {
        return is_numeric($body['expires_in'] ?? null) ? now()->addSeconds((int) $body['expires_in']) : null;
    }

    /**
     * Call the token URL with the app's client id and secret, as the app wants them sent.
     *
     * @param  array<string, string>  $params
     *
     * @return array<string, mixed>
     *
     * @throws ConnectorFailed
     * @throws ConnectionException
     */
    private function request(Connector $connector, array $params, string $operation): array
    {
        $clientId = $connector->oauthClient('client_id');
        $clientSecret = $connector->oauthClient('client_secret');
        $tokenUrl = $connector->oauth['token_url'] ?? null;

        if ($clientId === null || $clientSecret === null || $tokenUrl === null) {
            $message = "{$connector->name} can't be connected on this server yet.";

            // A refresh is not refused by a missing setting, so the account must not be marked to be reconnected.
            throw $operation === 'refresh' ? new RuntimeException($message) : new ConnectorFailed($message);
        }

        $request = Http::acceptJson()->timeout(30)->connectTimeout(10);

        $response = match ($connector->oauth['token_auth'] ?? null) {
            'basic' => $request->withBasicAuth($clientId, $clientSecret)->asJson()->post($tokenUrl, $params),
            'json' => $request->asJson()->post($tokenUrl, ['client_id' => $clientId, 'client_secret' => $clientSecret, ...$params]),
            default => $request->asForm()->post($tokenUrl, ['client_id' => $clientId, 'client_secret' => $clientSecret, ...$params]),
        };

        return $this->validated($connector, $response, $operation);
    }

    /**
     * Get the token answer, or fail without echoing the provider's body to the user.
     *
     * A provider that is down or busy, or a refresh refused because of our own client id or secret, throws a plain error
     * rather than a refusal, so the account isn't marked to be reconnected for it.
     *
     * @return array<string, mixed>
     *
     * @throws ConnectorFailed
     */
    private function validated(Connector $connector, Response $response, string $operation): array
    {
        if ($response->serverError() || $response->tooManyRequests()) {
            throw $response->toException() ?? new RuntimeException("{$connector->name} is not answering right now.");
        }

        $body = $response->json();

        if ($response->failed() || ! is_array($body) || isset($body['error']) || ! is_string($body['access_token'] ?? null) || trim($body['access_token']) === '') {
            Log::warning("OAuth token {$operation} failed.", ['connector' => $connector->key, 'status' => $response->status(), 'body' => Str::limit($response->body(), 500)]);

            if ($operation === 'refresh' && is_array($body) && in_array($body['error'] ?? null, self::CLIENT_ERRORS, true)) {
                throw new RuntimeException("{$connector->name} refused this server's OAuth client id or secret.");
            }

            throw new ConnectorFailed("{$connector->name} didn't return a usable access token. Please try connecting again.");
        }

        $tokens = [];

        foreach ($body as $key => $value) {
            $tokens[(string) $key] = $value;
        }

        return $tokens;
    }
}
