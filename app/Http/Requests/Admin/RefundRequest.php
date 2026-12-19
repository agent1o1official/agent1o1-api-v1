<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Override;

/** Validate a refund: a Stripe payment intent or Razorpay payment id, and an amount when partial. */
final class RefundRequest extends StepUpRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [...parent::rules(), 'payment_reference' => ['required', 'string', 'regex:/^(pi|pay)_[A-Za-z0-9]+$/'], 'amount_cents' => ['nullable', 'integer', 'min:1']];
    }
}
