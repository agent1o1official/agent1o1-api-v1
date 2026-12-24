<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate credit notification settings; null thresholds go back to the defaults. */
final class UpdateCreditNotificationsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'out_of_credits_enabled' => ['sometimes', 'boolean'],
            'thresholds' => ['sometimes', 'nullable', 'array', 'max:'.config()->integer('billing.credit_notifications.maximum_thresholds')],
            'thresholds.*' => ['integer', 'min:1', 'max:100', 'distinct'],
        ];
    }
}
