<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Models\Auth\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Rules\RequiredIf;

/** Validate that the user really means to delete their account. */
final class DeleteAccountRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Accounts made through Google or GitHub never chose a password, so they only confirm the email.
     *
     * @return array<string, array<int, ValidationRule|In|RequiredIf|string>>
     */
    public function rules(): array
    {
        return [
            'confirm_email' => ['required', 'string', Rule::in([$this->user()?->email])],
            'current_password' => [Rule::requiredIf(fn (): bool => $this->user() instanceof User && ! $this->user()->socialAccounts()->exists()), 'nullable', 'string', 'current_password:api'],
        ];
    }
}
