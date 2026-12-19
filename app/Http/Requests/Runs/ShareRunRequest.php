<?php

declare(strict_types=1);

namespace App\Http\Requests\Runs;

use App\Services\Runs\RunShares;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/** Validate what a run's public link shows and how long it lasts; a later share changes only what it sends. */
final class ShareRunRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|In|string>>
     */
    public function rules(): array
    {
        return [
            'show_input' => ['sometimes', 'boolean'],
            'show_output' => ['sometimes', 'boolean'],
            'show_steps' => ['sometimes', 'boolean'],
            'show_branding' => ['sometimes', 'boolean'],
            'expires_in_days' => ['sometimes', 'nullable', 'integer', Rule::in(RunShares::EXPIRY_DAYS)],
        ];
    }

    /**
     * Get the settings, typed.
     *
     * @return array{show_input?: bool, show_output?: bool, show_steps?: bool, show_branding?: bool, expires_in_days?: ?int}
     */
    public function settings(): array
    {
        $settings = [];

        foreach (['show_input', 'show_output', 'show_steps', 'show_branding'] as $key) {
            if ($this->has($key)) {
                $settings[$key] = $this->boolean($key);
            }
        }

        if ($this->has('expires_in_days')) {
            $settings['expires_in_days'] = $this->filled('expires_in_days') ? $this->integer('expires_in_days') : null;
        }

        return $settings;
    }
}
