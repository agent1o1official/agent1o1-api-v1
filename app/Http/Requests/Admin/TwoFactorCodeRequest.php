<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

/** Validate the code that confirms two-factor setup. */
final class TwoFactorCodeRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:16'],
        ];
    }
}
