<?php

declare(strict_types=1);

namespace App\Http\Requests\Workspaces;

use App\Services\Auth\Timezones;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a new workspace. */
final class StoreWorkspaceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
        ];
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
