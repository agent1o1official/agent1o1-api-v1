<?php

declare(strict_types=1);

namespace App\Http\Requests\Workspaces;

use App\Services\Auth\Timezones;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a change to a workspace's settings. */
final class UpdateWorkspaceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'timezone' => ['sometimes', 'required', 'string', 'timezone:all'],
        ];
    }

    /**
     * Get the settings to save.
     *
     * @return array{name?: string, timezone?: string}
     */
    public function settings(): array
    {
        /** @var array{name?: string, timezone?: string} $settings */
        $settings = $this->safe()->only(['name', 'timezone']);

        return $settings;
    }

    /** Give a timezone the browser still calls by its old name its current one, the only name the rules accept. */
    protected function prepareForValidation(): void
    {
        $timezone = Timezones::canonical($this->input('timezone'));

        if ($timezone !== null) {
            $this->merge(['timezone' => $timezone]);
        }
    }
}
