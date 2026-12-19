<?php

declare(strict_types=1);

namespace App\Http\Requests\Channels;

use Illuminate\Foundation\Http\FormRequest;

/** Validate renaming a device, refreshing its push token, or switching its pushes. */
final class UpdateDeviceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'push_token' => ['sometimes', 'nullable', 'string', 'max:512'],
            'push_enabled' => ['sometimes', 'boolean'],
            'app_version' => ['sometimes', 'nullable', 'string', 'max:32'],
        ];
    }
}
