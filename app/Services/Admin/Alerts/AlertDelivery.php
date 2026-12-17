<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts;

use App\Notifications\Admin\SecurityAlert;
use App\Services\Integrations\Secrets\PlatformSecrets;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Take an alert to whoever runs the platform: by mail, to a Discord channel and to a webhook, whichever are set.
 *
 * Nothing here is queued, as the queue may be what the alert is about, and
 * one place that can't be reached never keeps the alert from the others.
 */
final readonly class AlertDelivery
{
    private const int DISCORD_FIELDS = 25;

    private const string SECRET_KEY = '/token|secret|password|authorization|api_key|credential|signature/i';

    /** Create a new service instance. */
    public function __construct(private PlatformSecrets $secrets) {}

    /**
     * Send it, and tell whether it reached anyone.
     *
     * @param  array<string, mixed>  $context
     */
    public function send(string $event, string $summary, array $context = [], string $severity = 'warning'): bool
    {
        $facts = $this->facts($context);
        $severity = strtolower($severity);
        $summary = $this->secrets->redact($summary);

        $reached = [
            $this->attempt(fn (): bool => $this->mail($event, $summary, $facts)),
            $this->attempt(fn (): bool => $this->discord($event, $summary, $facts, $severity)),
            $this->attempt(fn (): bool => $this->webhook($event, $summary, $facts, $severity)),
        ];

        return in_array(true, $reached, true);
    }

    /**
     * Mail it to the fixed recipients.
     *
     * @param  array<string, string>  $facts
     */
    private function mail(string $event, string $summary, array $facts): bool
    {
        $recipients = config()->array('super_admin_alerts.recipients.mail', []);

        if ($recipients === []) {
            return false;
        }

        Notification::route('mail', $recipients)->notify(new SecurityAlert($event, $summary, $facts));

        return true;
    }

    /**
     * Post it to the Discord channel; names in it can't ping anyone there.
     *
     * @param  array<string, string>  $facts
     */
    private function discord(string $event, string $summary, array $facts, string $severity): bool
    {
        $url = config('super_admin_alerts.recipients.discord');

        if (! is_string($url) || $url === '') {
            return false;
        }

        $fields = array_slice($facts, 0, self::DISCORD_FIELDS, true);

        return Http::timeout(5)->connectTimeout(3)->post($url, [
            'embeds' => [[
                'title' => Str::limit($summary, 250),
                'color' => match ($severity) {
                    'critical' => 0xE11D48,
                    'info' => 0x2563EB,
                    default => 0xF59E0B,
                },
                'fields' => array_map(fn (string $name, string $value): array => ['name' => Str::limit($name, 250), 'value' => $value === '' ? '-' : Str::limit($value, 1000), 'inline' => true], array_keys($fields), $fields),
                'footer' => ['text' => "{$event} · ".config()->string('app.env')],
                'timestamp' => now()->toIso8601String(),
            ]],
            'allowed_mentions' => ['parse' => []],
        ])->throw()->successful();
    }

    /**
     * Post it to the webhook, signed over the exact body sent when a secret is set.
     *
     * @param  array<string, string>  $facts
     */
    private function webhook(string $event, string $summary, array $facts, string $severity): bool
    {
        $url = config('super_admin_alerts.recipients.webhook');

        if (! is_string($url) || $url === '') {
            return false;
        }

        $body = json_encode(['key' => $event, 'severity' => $severity, 'title' => $summary, 'context' => (object) $facts, 'environment' => config()->string('app.env'), 'occurred_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $secret = config('super_admin_alerts.recipients.webhook_secret');
        $signature = is_string($secret) && $secret !== '' ? ['X-Admin-Alert-Signature' => 'sha256='.hash_hmac('sha256', $body, $secret)] : [];

        return Http::timeout(5)->connectTimeout(3)->withHeaders($signature)->withBody($body, 'application/json')->post($url)->throw()->successful();
    }

    /**
     * Put the context in words, without anything secret.
     *
     * @param  array<string, mixed>  $context
     *
     * @return array<string, string>
     */
    private function facts(array $context): array
    {
        $facts = [];

        foreach ($context as $key => $value) {
            $text = match (true) {
                is_bool($value) => $value ? 'yes' : 'no',
                is_scalar($value), $value === null => (string) $value,
                default => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '',
            };

            $facts[Str::ucfirst(str_replace('_', ' ', $key))] = preg_match(self::SECRET_KEY, $key) === 1 ? '[redacted]' : $this->secrets->redact($text);
        }

        return $facts;
    }

    /**
     * Try one way, reporting it when it fails.
     *
     * @param  callable(): bool  $way
     */
    private function attempt(callable $way): bool
    {
        try {
            return $way();
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
