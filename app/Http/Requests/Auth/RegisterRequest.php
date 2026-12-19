<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Data\Auth\Registration;
use App\Models\Auth\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Validate a new account. */
final class RegisterRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Password|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'referral_code' => ['sometimes', 'nullable', 'string', 'max:32'],
            'referral_visitor_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }

    /** Turn the input into a registration. */
    public function toData(): Registration
    {
        return new Registration(
            name: $this->string('name')->toString(),
            email: $this->string('email')->toString(),
            password: $this->string('password')->toString(),
            referralCode: $this->string('referral_code')->toString() ?: null,
            referralVisitorId: $this->string('referral_visitor_id')->toString() ?: null,
        );
    }

    /** Match the email the way it is stored. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => User::normalizeEmail($this->input('email'))]);
        }
    }
}
