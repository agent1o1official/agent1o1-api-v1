<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;

/** Validate a subscription checkout. */
final class CheckoutSubscriptionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|In|string>>
     */
    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'uuid', 'exists:plans,id'],
            'interval' => ['required', Rule::enum(BillingInterval::class)],
            'gateway' => ['sometimes', 'nullable', Rule::enum(PaymentGateway::class)],
            'return_to' => ['sometimes', 'nullable', Rule::in(['onboarding'])],
        ];
    }

    /** Determine whether a hosted checkout should send the buyer back to the onboarding wizard rather than billing. */
    public function returnsToOnboarding(): bool
    {
        return $this->input('return_to') === 'onboarding';
    }
}
