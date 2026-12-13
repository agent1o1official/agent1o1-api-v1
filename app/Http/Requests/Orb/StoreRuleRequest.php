<?php

declare(strict_types=1);

namespace App\Http\Requests\Orb;

use Illuminate\Foundation\Http\FormRequest;

/** Validate a rule letting Orb take one action without asking. */
final class StoreRuleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'tool' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:1000'],
            'destination' => ['nullable', 'string', 'max:500'],
            'recipients' => ['nullable', 'array', 'max:50'],
            'recipients.*' => ['string', 'max:255'],
        ];
    }
}
