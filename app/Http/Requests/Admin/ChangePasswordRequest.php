<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rules\Password;
use Override;

/** Validate a super admin's new password: long, unlike the old one, and not known from a breach when that check is on. */
final class ChangePasswordRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $password = Password::min(config()->integer('super_admin_auth.password.min_length'))->letters()->numbers();

        if (config()->boolean('super_admin_auth.password.check_compromised')) {
            $password = $password->uncompromised();
        }

        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', $password],
        ];
    }
}
