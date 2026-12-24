<?php

declare(strict_types=1);

namespace App\Http\Requests\Integrations;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate a request for a node setting's choices. */
final class LoadNodeOptionsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request; only the account and the settings a list depends on are read.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'max:255'],
            'field' => ['required', 'string', 'max:255'],
            'config' => ['nullable', 'array', 'max:100'],
            'search' => ['nullable', 'string', 'max:200'],
            'cursor' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Get the node's settings so far.
     *
     * @return array<string, mixed>
     */
    public function config(): array
    {
        $config = [];

        foreach ($this->array('config') as $key => $value) {
            $config[(string) $key] = $value;
        }

        return $config;
    }
}
