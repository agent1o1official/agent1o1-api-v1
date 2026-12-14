<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\PaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A payment gateway event billing failed to handle, kept with its payload so it can be replayed; resolved once handled.
 *
 * @property PaymentGateway $gateway
 * @property string $event_id
 * @property ?string $type
 * @property ?array<string, mixed> $payload
 * @property ?string $error
 * @property int $attempts
 * @property CarbonImmutable $first_failed_at
 * @property CarbonImmutable $last_failed_at
 * @property ?CarbonImmutable $resolved_at
 */
#[Table('billing_webhook_failures')]
#[Fillable(['gateway', 'event_id', 'type', 'payload', 'error', 'attempts', 'first_failed_at', 'last_failed_at', 'resolved_at'])]
class WebhookFailure extends Model
{
    use HasUuids;

    /**
     * Keep the ones not handled yet.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function unresolved(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['gateway' => PaymentGateway::class, 'payload' => 'array', 'attempts' => 'integer', 'first_failed_at' => 'datetime', 'last_failed_at' => 'datetime', 'resolved_at' => 'datetime'];
    }
}
