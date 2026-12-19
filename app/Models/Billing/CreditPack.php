<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\CreditPackStatus;
use App\Enums\Billing\PaymentGateway;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A workspace's purchase of a credit pack; its credits are a top-up grant that never expires.
 *
 * @property CreditPackStatus $status
 * @property ?PaymentGateway $gateway
 * @property ?CarbonImmutable $purchased_at
 * @property-read Workspace $workspace
 */
#[Fillable([
    'workspace_id', 'purchased_by', 'pack_key', 'credits_amount', 'price_cents', 'currency', 'gateway',
    'checkout_reference', 'payment_reference', 'status', 'purchased_at',
])]
class CreditPack extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'status' => 'pending',
        'checkout_reference' => null,
        'payment_reference' => null,
        'purchased_at' => null,
    ];

    /**
     * Get the workspace that bought it.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CreditPackStatus::class,
            'gateway' => PaymentGateway::class,
            'credits_amount' => 'integer',
            'price_cents' => 'integer',
            'purchased_at' => 'datetime',
        ];
    }
}
