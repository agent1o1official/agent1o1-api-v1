<?php

declare(strict_types=1);

namespace App\Services\Channels\Push;

use App\Contracts\Channels\PushDriver;
use App\Data\Channels\PushMessage;
use App\Exceptions\Channels\PushTokenInvalid;
use App\Models\Channels\Device;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Push through Firebase Cloud Messaging (HTTP v1), signing in as the project's service account. */
final class FcmPushDriver implements PushDriver
{
    /** Determine whether a project and service account are set. */
    public function isAvailable(): bool
    {
        return filled(config('channels.push.fcm.project_id')) && $this->serviceAccount() !== [];
    }

    /** Push a message; a token Firebase no longer knows is invalid. */
    public function send(Device $device, PushMessage $message): void
    {
        $response = Http::withToken($this->accessToken())->timeout(15)->asJson()->post('https://fcm.googleapis.com/v1/projects/'.Cast::string(config('channels.push.fcm.project_id')).'/messages:send', ['message' => [
            'token' => $device->push_token,
            'notification' => array_filter(['title' => $message->title, 'body' => $message->body], fn (?string $value): bool => $value !== null),
            'data' => $message->payload(),
        ]]);

        if ($response->status() === 404 || ($response->status() === 400 && str_contains($response->body(), 'registration token'))) {
            throw new PushTokenInvalid('Firebase no longer knows this device.');
        }

        if ($response->failed()) {
            throw new RuntimeException("Firebase refused the push (HTTP {$response->status()}).");
        }
    }

    /** Get an access token for the service account, cached until shortly before it expires. */
    private function accessToken(): string
    {
        $cached = Cache::get('channels:push:fcm-token');

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $account = $this->serviceAccount();

        if ($account === []) {
            throw new RuntimeException('The Firebase service account is not set.');
        }

        $now = time();
        $segments = [
            $this->base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            $this->base64Url((string) json_encode(['iss' => $account['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600])),
        ];

        if (! openssl_sign(implode('.', $segments), $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The Firebase service account key could not sign.');
        }

        $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => implode('.', [...$segments, $this->base64Url(Cast::string($signature))])]);
        $token = Cast::string($response->json('access_token'));

        if ($token === '') {
            throw new RuntimeException('Google refused the Firebase service account.');
        }

        Cache::put('channels:push:fcm-token', $token, now()->addSeconds(max(60, Cast::int($response->json('expires_in') ?? 3600) - 300)));

        return $token;
    }

    /**
     * Get the service account's email and key, from its JSON.
     *
     * @return array{client_email: string, private_key: string}|array{}
     */
    private function serviceAccount(): array
    {
        $decoded = json_decode(Cast::string(config('channels.push.fcm.service_account')), true);
        $email = is_array($decoded) ? Cast::string($decoded['client_email'] ?? null) : '';
        $key = is_array($decoded) ? Cast::string($decoded['private_key'] ?? null) : '';

        return $email === '' || $key === '' ? [] : ['client_email' => $email, 'private_key' => $key];
    }

    /** Base64url-encode a value. */
    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
