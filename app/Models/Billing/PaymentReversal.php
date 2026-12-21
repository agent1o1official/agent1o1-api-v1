<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\PaymentGateway;
use Database\Factories\Billing\PaymentReversalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A refund or dispute a gateway reported for a payment, kept so a purchase confirmed later is not activated.
 *
 * @property PaymentGateway $gateway
 * @property string $payment_reference
 * @property bool $partial
 *
 * @use HasFactory<PaymentReversalFactory>
 */
#[Fillable(['gateway', 'payment_reference', 'customer_id', 'reason', 'partial'])]
class PaymentReversal extends Model
{
    /** @use HasFactory<PaymentReversalFactory> */
    use HasFactory;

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
            'partial' => 'boolean',
        ];
    }
}
