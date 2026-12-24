<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\ChannelType;
use App\Enums\Notifications\DeliveryStatus;
use App\Models\Notifications\NotificationChannel;
use App\Models\Notifications\NotificationDelivery;
use App\Notifications\Notifications\ChannelDisabled;
use App\Services\Http\SafeHttp;
use App\Services\Notifications\DeliveryErrors;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Post one delivery to its channel; webhooks are signed.
 *
 * A failure counts against the channel, which is switched off, and its
 * owners and admins told, after too many in a row.
 */
final readonly class DeliverToChannel
{
    public function __construct(
        private SafeHttp $http,
        private SendNotification $sendNotification,
    ) {}

    /** Post the delivery and record the outcome; get whether a later retry could succeed. A failure that will be retried doesn't count toward switching the channel off. A test is posted even to a channel that is switched off. */
    public function handle(NotificationDelivery $delivery, bool $lastAttempt = true, bool $isTest = false): bool
    {
        $channel = $delivery->channel;

        if ($delivery->status === DeliveryStatus::Delivered) {
            return false;
        }

        if (! $channel->is_active && ! $isTest) {
            if ($delivery->status === DeliveryStatus::Pending) {
                $delivery->update(['status' => DeliveryStatus::Failed, 'error' => 'The channel was switched off before this could be sent.']);
            }

            return false;
        }

        $delivery->increment('attempts');

        try {
            $response = $this->http->postJson($channel->config['url'], $delivery->payload, $this->headers($channel, $delivery->payload));
        } catch (InvalidArgumentException $exception) {
            return $this->fail($delivery, $exception->getMessage(), retryable: false, lastAttempt: $lastAttempt);
        } catch (Throwable $exception) {
            // The HTTP client names the full URL, and viewers can read this error.
            return $this->fail($delivery, 'Could not reach the channel: '.DeliveryErrors::scrub($exception->getMessage()), retryable: true, lastAttempt: $lastAttempt);
        }

        if (! $response->successful()) {
            return $this->fail($delivery, "The channel answered HTTP {$response->status()}.", retryable: $response->serverError() || in_array($response->status(), [408, 429], true), lastAttempt: $lastAttempt);
        }

        $delivery->update(['status' => DeliveryStatus::Delivered, 'delivered_at' => now(), 'error' => null]);
        // A query, since another worker may have counted a failure after this channel was loaded.
        NotificationChannel::query()->whereKey($channel->id)->update(['consecutive_failures' => 0, 'last_delivered_at' => now()]);

        return false;
    }

    /**
     * Get a webhook's headers: its own, and the signature.
     *
     * @param  array<string, mixed>  $payload
     *
     * @return array<string, string>
     */
    private function headers(NotificationChannel $channel, array $payload): array
    {
        if ($channel->type !== ChannelType::Webhook) {
            return [];
        }

        $timestamp = (string) now()->getTimestamp();

        return [
            ...$channel->config['headers'] ?? [],
            config()->string('notifications.channels.timestamp_header') => $timestamp,
            config()->string('notifications.channels.signature_header') => 'sha256='.hash_hmac('sha256', $timestamp.'.'.json_encode($payload), (string) $channel->signing_secret),
        ];
    }

    /** Record a failure, switching the channel off after too many deliveries in a row failed for good. */
    private function fail(NotificationDelivery $delivery, string $error, bool $retryable, bool $lastAttempt): bool
    {
        $delivery->update(['status' => DeliveryStatus::Failed, 'error' => Str::limit($error, 480)]);

        $counted = $retryable && ! $lastAttempt ? 0 : 1;
        $threshold = config()->integer('notifications.channels.disable_after_failures');

        // The row is locked so workers failing at once each count, and only one switches the channel off.
        $switchedOff = DB::transaction(function () use ($delivery, $error, $counted, $threshold): ?NotificationChannel {
            $channel = NotificationChannel::query()->whereKey($delivery->notification_channel_id)->lockForUpdate()->first();

            if ($channel === null) {
                return null;
            }

            $channel->forceFill([
                'consecutive_failures' => $channel->consecutive_failures + $counted,
                'last_failed_at' => now(),
                'last_error' => Str::limit($error, 480),
            ]);

            $switchingOff = $channel->is_active && $threshold > 0 && $channel->consecutive_failures >= $threshold;

            if ($switchingOff) {
                $channel->forceFill(['is_active' => false, 'disabled_at' => now()]);
            }

            $channel->save();
            $delivery->setRelation('channel', $channel);

            return $switchingOff ? $channel : null;
        });

        if ($switchedOff instanceof NotificationChannel) {
            $this->sendNotification->handle($switchedOff->workspace->ownersAndAdmins(), new ChannelDisabled($switchedOff));

            return false;
        }

        return $retryable;
    }
}
