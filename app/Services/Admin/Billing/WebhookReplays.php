<?php

declare(strict_types=1);

namespace App\Services\Admin\Billing;

use App\Actions\Billing\IngestBillingWebhook;
use App\Data\Billing\WebhookDelivery;
use App\Enums\Billing\PaymentGateway;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;
use Throwable;

/** Run a Stripe event through billing's webhook handling again, for one Stripe gave up retrying; the event is fetched back from Stripe with our key, so no signature applies. */
final readonly class WebhookReplays
{
    public function __construct(private StripeClient $stripe, private IngestBillingWebhook $ingest, private AdminAudit $audit) {}

    /**
     * Replay one.
     *
     * @return array{gateway: string, event_id: string, type: string}
     *
     * @throws AdminRefused
     */
    public function replay(SuperAdmin $actor, string $eventId, string $reason): array
    {
        try {
            $payload = Cast::array($this->stripe->events->retrieve($eventId)->toArray());
        } catch (InvalidRequestException) {
            throw new AdminRefused('Stripe has no such event; it keeps events for 30 days.', 404);
        } catch (ApiErrorException) {
            throw new AdminRefused('Stripe could not be reached. Try again in a moment.', 502);
        }

        $type = is_string($payload['type'] ?? null) ? $payload['type'] : 'unknown';

        try {
            $handled = $this->ingest->handle(new WebhookDelivery(PaymentGateway::Stripe, $eventId, $type, $payload));
        } catch (Throwable $e) {
            report($e);

            throw new AdminRefused('The handler failed again: '.Str::limit($e->getMessage(), 200, ''), 502);
        }

        if (! $handled) {
            throw new AdminRefused('This event was already processed, so replaying it would do nothing.', 409);
        }

        $this->audit->record($actor, 'billing.webhook_replayed', after: ['gateway' => 'stripe', 'event_id' => $eventId, 'type' => $type], reason: $reason);

        return ['gateway' => 'stripe', 'event_id' => $eventId, 'type' => $type];
    }
}
