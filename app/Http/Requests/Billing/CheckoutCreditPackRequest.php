<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\Billing\PaymentGateway;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate a credit pack checkout. */
final class CheckoutCreditPackRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'pack_key' => ['required', 'string'],
            'gateway' => ['sometimes', 'nullable', Rule::enum(PaymentGateway::class)],
        ];
    }
}
