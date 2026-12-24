<?php

declare(strict_types=1);

namespace App\Http\Requests\Orb;

use Illuminate\Foundation\Http\FormRequest;

/** Validate allowing or declining one of Orb's decisions. */
final class DecideRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:2000'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /** Get the note, if any. */
    public function note(): ?string
    {
        return $this->filled('note') ? $this->string('note')->toString() : null;
    }
}
