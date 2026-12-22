<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\PaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * A gateway webhook claimed for handling; once completed, a redelivery is skipped.
 *
 * @property PaymentGateway $gateway
 * @property CarbonImmutable $processed_at when it was last claimed
 * @property ?CarbonImmutable $completed_at
 */
#[Fillable(['gateway', 'event_id', 'type', 'processed_at', 'completed_at'])]
class ProcessedWebhookEvent extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'completed_at' => null,
    ];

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
            'completed_at' => 'datetime',
        ];
    }
}
