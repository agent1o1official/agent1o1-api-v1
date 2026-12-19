<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Models\Ai\ModelCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a one-shot builder assist: the model picked and, for some, a note, an instruction or a step. */
final class BuilderAssistRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'model_catalog_id' => ['nullable', 'uuid', Rule::exists('model_catalog', 'id')->where('is_active', true)->where('is_internal', false)],
            'note' => ['nullable', 'string', 'max:2000'],
            'instruction' => ['nullable', 'string', 'max:4000'],
            'type' => ['nullable', 'string', 'max:255'],
            'key' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Get the model the member picked, if any. */
    public function pickedModel(): ?ModelCatalog
    {
        return $this->filled('model_catalog_id') ? ModelCatalog::query()->find($this->string('model_catalog_id')->toString()) : null;
    }

    /** Get a text field, or null when it is empty. */
    public function text(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->toString() : null;
    }
}
