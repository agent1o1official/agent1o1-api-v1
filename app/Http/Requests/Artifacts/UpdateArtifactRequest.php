<?php

declare(strict_types=1);

namespace App\Http\Requests\Artifacts;

use App\Enums\Artifacts\ArtifactAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate renaming a piece of work or changing who in the workspace can open it. */
final class UpdateArtifactRequest extends FormRequest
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
            'access' => ['sometimes', 'required', Rule::enum(ArtifactAccess::class)],
        ];
    }
}
