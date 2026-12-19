<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Enums\Workflows\BuilderMessageMode;
use App\Rules\Artifacts\MessageFiles;
use App\Services\Integrations\Registry\NodeRegistry;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a builder message, with the steps, accounts and files it picked. */
final class StoreBuilderMessageRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'message' => ['required_without_all:files,attachments', 'nullable', 'string', 'max:10000'],
            'mode' => ['nullable', Rule::enum(BuilderMessageMode::class)],
            'model_catalog_id' => ['nullable', 'uuid', Rule::exists('model_catalog', 'id')->where('is_active', true)->where('is_internal', false)],
            'context' => ['nullable', 'array:nodes,credentials'],
            'context.nodes' => ['array', 'max:20'],
            'context.nodes.*' => ['string', 'distinct', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! resolve(NodeRegistry::class)->has($value)) {
                    $fail('That step type is not available to the builder.');
                }
            }],
            'context.credentials' => ['array', 'max:20'],
            'context.credentials.*' => ['uuid', 'distinct'],
            ...MessageFiles::rules(),
        ];
    }
}
