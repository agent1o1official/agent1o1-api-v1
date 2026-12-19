<?php

declare(strict_types=1);

namespace App\Http\Requests\Orb;

use Illuminate\Foundation\Http\FormRequest;

/** Validate changing a rule or switching it off. */
final class UpdateRuleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'description' => ['sometimes', 'string', 'max:1000'],
            'destination' => ['sometimes', 'nullable', 'string', 'max:500'],
            'recipients' => ['sometimes', 'nullable', 'array', 'max:50'],
            'recipients.*' => ['string', 'max:255'],
            'enabled' => ['sometimes', 'boolean'],
        ];
    }
}
