<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Http\Requests\Auth\Concerns\ConfirmsIdentity;
use App\Models\Auth\User;
use App\Services\Auth\Timezones;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/** Validate a profile change. */
final class UpdateProfileRequest extends FormRequest
{
    use ConfirmsIdentity;

    /**
     * Get the validation rules that apply to the request.
     *
     * An email waiting on another account's confirmation counts as taken, so two accounts never race for one address.
     *
     * @return array<string, array<int, ValidationRule|Unique|Closure|string>>
     */
    public function rules(): array
    {
        $userId = $this->user()?->getKey();

        return [
            ...$this->identityRules(),
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes', 'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($userId),
                Rule::unique('users', 'pending_email')->ignore($userId),
            ],
            'timezone' => ['sometimes', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== null && Timezones::canonical($value) === null) {
                    $fail('The timezone is not valid.');
                }
            }],
        ];
    }

    /** Determine whether the request moves the account to another email. */
    protected function needsIdentity(): bool
    {
        $user = $this->user();

        return $user instanceof User && is_string($this->input('email')) && $this->input('email') !== $user->email;
    }

    /** Match the email the way it is stored. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => User::normalizeEmail($this->input('email'))]);
        }
    }
}
