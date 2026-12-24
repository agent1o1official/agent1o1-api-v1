<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\PaymentGateway;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to bill a workspace's overage credits, with how many each period contributed.
 *
 * status is pending while the gateway is asked, then paid, failed, or unconfirmed when the gateway's answer was lost.
 *
 * @property ?PaymentGateway $gateway
 * @property array<string, int> $periods
 */
#[Fillable(['workspace_id', 'gateway', 'credits', 'amount_cents', 'periods', 'status', 'invoice_reference', 'failure'])]
class OverageInvoice extends Model
{
    use HasUuids;

    /**
     * Get the workspace billed.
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
            'periods' => 'array',
            'credits' => 'integer',
            'amount_cents' => 'integer',
        ];
    }
}
