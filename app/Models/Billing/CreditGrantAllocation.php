<?php

declare(strict_types=1);

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How many credits one grant paid towards one charge. */
#[Fillable(['credit_transaction_id', 'credit_grant_id', 'credits'])]
class CreditGrantAllocation extends Model
{
    use HasUuids;

    /**
     * Get the charge.
     *
     * @return BelongsTo<CreditTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(CreditTransaction::class, 'credit_transaction_id');
    }

    /**
     * Get the grant that paid.
     *
     * @return BelongsTo<CreditGrant, $this>
     */
    public function grant(): BelongsTo
    {
        return $this->belongsTo(CreditGrant::class, 'credit_grant_id');
    }
}
