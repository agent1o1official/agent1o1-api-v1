<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;
use Carbon\CarbonInterface;

/** Tell owners and admins a subscription payment failed, how many times, what stops until it goes through, and when it is tried again. */
final class PaymentFailed extends AppNotification
{
    public function __construct(Workspace $workspace, int $attempt = 1, ?string $subscriptionId = null, ?string $invoiceId = null, ?CarbonInterface $nextAttemptAt = null)
    {
        parent::__construct(
            type: NotificationType::PaymentFailed,
            title: $attempt > 1 ? "Payment for {$workspace->name} failed again (attempt {$attempt})" : "A payment for {$workspace->name} failed",
            body: ($attempt > 1 ? 'We still could not charge your payment method.' : 'We could not charge your payment method.')
                .($subscriptionId === null ? '' : ' Paid features are paused until a payment goes through, so new work may be refused.')
                .match (true) {
                    $nextAttemptAt instanceof CarbonInterface => " We will try again on {$nextAttemptAt->toFormattedDateString()}, or update your payment method now".($subscriptionId === null ? '.' : ' to get them back at once.'),
                    $subscriptionId === null => ' Update your payment method.',
                    default => ' Update your payment method to get them back.',
                },
            data: ['attempt' => $attempt, 'subscription_id' => $subscriptionId, 'invoice_id' => $invoiceId, 'next_attempt_at' => $nextAttemptAt?->toIso8601String()],
            workspaceId: $workspace->id,
        );
    }

    /** Get the key that sends each failed attempt once, however many webhooks report it. */
    public function idempotencyKey(): ?string
    {
        $subscriptionId = $this->data['subscription_id'] ?? null;
        $attempt = $this->data['attempt'] ?? 1;

        return is_string($subscriptionId) && is_int($attempt) ? "payment-failed:{$subscriptionId}:{$attempt}" : null;
    }
}
