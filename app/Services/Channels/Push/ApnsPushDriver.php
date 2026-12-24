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

/** Push to iPhones through Apple's push service, signing in with the team's .p8 key. */
final class ApnsPushDriver implements PushDriver
{
    /** Determine whether the team, key and app are set. */
    public function isAvailable(): bool
    {
        return filled(config('channels.push.apns.team_id')) && filled(config('channels.push.apns.key_id')) && filled(config('channels.push.apns.private_key')) && filled(config('channels.push.apns.bundle_id'));
    }

    /** Push a message; a token Apple no longer accepts is invalid. */
    public function send(Device $device, PushMessage $message): void
    {
        $host = config('channels.push.apns.production') === true ? 'https://api.push.apple.com' : 'https://api.sandbox.push.apple.com';
        $response = Http::withOptions(['version' => 2.0])->withToken($this->token())->withHeaders([
            'apns-topic' => Cast::string(config('channels.push.apns.bundle_id')),
            'apns-push-type' => 'alert',
        ])->timeout(15)->asJson()->post("{$host}/3/device/{$device->push_token}", [
            'aps' => ['alert' => array_filter(['title' => $message->title, 'body' => $message->body], fn (?string $value): bool => $value !== null), 'sound' => 'default'],
            ...$message->payload(),
        ]);

        if ($response->status() === 410 || in_array($response->json('reason'), ['BadDeviceToken', 'Unregistered', 'DeviceTokenNotForTopic'], true)) {
            throw new PushTokenInvalid('Apple no longer accepts this device.');
        }

        if ($response->failed()) {
            throw new RuntimeException('Apple refused the push: '.Cast::string($response->json('reason') ?? "HTTP {$response->status()}"));
        }
    }

    /** Get the provider token, reused for 50 minutes as Apple asks. */
    private function token(): string
    {
        $cached = Cache::get('channels:push:apns-token');

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $segments = [
            $this->base64Url((string) json_encode(['alg' => 'ES256', 'kid' => Cast::string(config('channels.push.apns.key_id'))])),
            $this->base64Url((string) json_encode(['iss' => Cast::string(config('channels.push.apns.team_id')), 'iat' => time()])),
        ];

        if (! openssl_sign(implode('.', $segments), $der, Cast::string(config('channels.push.apns.private_key')), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The APNs key could not sign.');
        }

        $token = implode('.', [...$segments, $this->base64Url($this->rawSignature(Cast::string($der)))]);
        Cache::put('channels:push:apns-token', $token, now()->addMinutes(50));

        return $token;
    }

    /** Turn OpenSSL's DER-encoded ECDSA signature into the 64 raw bytes a JWT carries. */
    private function rawSignature(string $der): string
    {
        $offset = 3;
        $parts = [];

        for ($index = 0; $index < 2; $index++) {
            $length = ord($der[$offset]);
            $parts[] = str_pad(ltrim(substr($der, $offset + 1, $length), "\x00"), 32, "\x00", STR_PAD_LEFT);
            $offset += $length + 2;
        }

        return implode('', $parts);
    }

    /** Base64url-encode a value. */
    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
