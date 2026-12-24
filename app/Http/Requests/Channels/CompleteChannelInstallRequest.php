<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate the state and code Slack or Discord sent back. */
final class CompleteChannelInstallRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'state' => ['required', 'string', 'max:200'],
            'code' => ['required', 'string', 'max:2000'],
        ];
    }
}
