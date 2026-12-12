<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\Billing\CancellationReason;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate a cancellation; the reason and comment are optional. */
final class CancelSubscriptionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['sometimes', 'nullable', Rule::enum(CancellationReason::class)],
            'comment' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
