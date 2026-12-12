<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\PaymentGateway;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A gateway webhook already handled, so a redelivery is skipped.
 *
 * @property PaymentGateway $gateway
 */
#[Fillable(['gateway', 'event_id', 'type', 'processed_at'])]
class ProcessedWebhookEvent extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'processed_at' => 'datetime',
        ];
    }
}
