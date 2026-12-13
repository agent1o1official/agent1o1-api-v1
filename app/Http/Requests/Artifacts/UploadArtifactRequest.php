<?php

declare(strict_types=1);

namespace App\Http\Requests\Artifacts;

use App\Enums\Artifacts\ArtifactKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate uploading a file, optionally as the next version of an existing piece of work. */
final class UploadArtifactRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.config()->integer('artifacts.max_upload_kilobytes')],
            'title' => ['nullable', 'string', 'max:255'],
            'kind' => ['nullable', Rule::enum(ArtifactKind::class)],
            'group_id' => ['nullable', 'uuid'],
        ];
    }
}
