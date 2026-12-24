<?php

declare(strict_types=1);

namespace App\Http\Requests\Artifacts;

use Illuminate\Foundation\Http\FormRequest;

/** Validate sharing a piece of work with a member. */
final class ShareArtifactRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['user_id' => ['required', 'uuid']];
    }
}
