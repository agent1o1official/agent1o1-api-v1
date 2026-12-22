<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\PaymentGateway;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A workspace's customer record at one gateway.
 *
 * @property PaymentGateway $gateway
 * @property ?string $subscription_checkout_id the last subscription checkout opened, so it can be closed before another
 */
#[Fillable(['workspace_id', 'gateway', 'gateway_customer_id', 'subscription_checkout_id'])]
class BillingCustomer extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'subscription_checkout_id' => null,
    ];

    /**
     * Get the workspace.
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
            'gateway' => PaymentGateway::class,
        ];
    }
}
