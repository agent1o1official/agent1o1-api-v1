<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Ai\AiEndpoint;
use Illuminate\Validation\Rule;
use Override;

/** Validate an operator endpoint. */
final class AiEndpointRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $endpoint = $this->route('endpoint');
        $required = $endpoint instanceof AiEndpoint ? 'sometimes' : 'required';

        return [
            'slug' => [$required, 'string', 'max:40', 'regex:/^[a-z][a-z0-9-]*$/', Rule::unique('ai_endpoints', 'slug')->ignore($endpoint instanceof AiEndpoint ? $endpoint->id : null)],
            'name' => [$required, 'string', 'max:80'],
            'base_url' => [$required, 'string', 'max:500'],
            'api_key' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_enabled' => ['sometimes', 'boolean'],
            'workspace_requests_per_minute' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'total_requests_per_minute' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Get the details given.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->validated();
    }
}
