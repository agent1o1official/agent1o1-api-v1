<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Enums\Workflows\BuilderSessionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate renaming, archiving or unarchiving a builder session. */
final class UpdateBuilderSessionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::in([BuilderSessionStatus::Active->value, BuilderSessionStatus::Archived->value])],
        ];
    }
}
