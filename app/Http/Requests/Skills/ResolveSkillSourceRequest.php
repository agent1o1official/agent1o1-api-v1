<?php

declare(strict_types=1);

namespace App\Http\Requests\Skills;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Validate how to settle a two-way sync conflict. */
final class ResolveSkillSourceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'path' => ['present', 'nullable', 'string', 'max:500'],
            'resolution' => ['required', 'in:local,remote,merged'],
            'files' => ['required_if:resolution,merged', 'array', 'max:61'],
            'files.*' => ['string', 'max:262144'],
            'commit_sha' => ['required', 'string', 'max:64'],
        ];
    }

    /**
     * Get the combined skill's files.
     *
     * @return ?array<string, string>
     */
    public function files(): ?array
    {
        if (! $this->has('files')) {
            return null;
        }

        $files = [];

        foreach ($this->array('files') as $path => $content) {
            if (is_string($path) && is_string($content)) {
                $files[$path] = $content;
            }
        }

        return $files;
    }
}
