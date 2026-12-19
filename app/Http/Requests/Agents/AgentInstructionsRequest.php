<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Models\Ai\ModelCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a member asks of the instruction writer: an optional change, the text to start from, and a model. */
final class AgentInstructionsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'change' => ['nullable', 'string', 'max:2000'],
            'current' => ['nullable', 'string', 'max:50000'],
            'model_catalog_id' => ['nullable', 'uuid', Rule::exists('model_catalog', 'id')->where('is_active', true)->where('is_internal', false)],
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
