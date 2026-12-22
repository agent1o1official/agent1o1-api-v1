<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Auth\Concerns\ConfirmsIdentity;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/** Validate that the user really means to delete their account. */
final class DeleteAccountRequest extends FormRequest
{
    use ConfirmsIdentity;

    /**
     * Get the validation rules that apply to the request.
     *
     * Accounts that never chose a password confirm with an emailed code instead.
     *
     * @return array<string, array<int, ValidationRule|In|string>>
     */
    public function rules(): array
    {
        return [
            'confirm_email' => ['required', 'string', Rule::in([$this->user()?->email])],
            ...$this->identityRules(),
        ];
    }
}
