<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate what Razorpay's checkout modal reported on success: a subscription or an order payment. */
final class ConfirmRazorpayRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'razorpay_subscription_id' => ['required_without:razorpay_order_id', 'prohibits:razorpay_order_id', 'string'],
            'razorpay_order_id' => ['required_without:razorpay_subscription_id', 'string'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ];
    }
}
