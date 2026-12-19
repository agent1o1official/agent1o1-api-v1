<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use Illuminate\Foundation\Http\FormRequest;

/** Validate undoing a builder draft to a snapshot. */
final class RestoreBuilderVersionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['draft_lock_version' => ['nullable', 'integer', 'min:0']];
    }
}
