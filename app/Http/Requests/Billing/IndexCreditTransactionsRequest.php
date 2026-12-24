<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

/** Validate the filters of the credit ledger: one kind of work, and the last days. */
final class IndexCreditTransactionsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'source_type' => ['sometimes', 'string', 'max:100'],
            'days' => ['sometimes', 'integer', 'min:1', 'max:365'],
        ];
    }
}
