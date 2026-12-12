<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\Billing\CancellationOffer;
use App\Enums\Billing\CancellationReason;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/** Validate an accepted cancellation offer. */
final class AcceptCancellationOfferRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'offer' => ['required', Rule::enum(CancellationOffer::class)],
            'reason' => ['required', Rule::enum(CancellationReason::class)],
            'comment' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
