<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a two-factor code, and the challenge it answers when signing in. */
final class TwoFactorCodeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'challenge_token' => [$this->routeIs('*.2fa.verify') ? 'required' : 'prohibited', 'string'],
            'code' => ['required', 'string'],
        ];
    }
}
