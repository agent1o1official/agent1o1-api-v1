<?php

declare(strict_types=1);

namespace App\Models\Triggers;

use App\Enums\Triggers\ProviderEventStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * An event a provider pushed, kept in an inbox before it is routed, so a provider's retry is stored once.
 *
 * @property array<string, mixed> $payload
 * @property ProviderEventStatus $status
 * @property CarbonImmutable $received_at
 * @property ?CarbonImmutable $processed_at
 */
#[Fillable(['provider', 'event_id', 'event_type', 'routing_key', 'payload', 'status', 'error', 'received_at', 'processed_at'])]
class ProviderEvent extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'status' => 'received',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => ProviderEventStatus::class,
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
