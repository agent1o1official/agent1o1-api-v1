<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models;

use App\Http\Requests\Admin\StepUpRequest;
use App\Services\Admin\Models\EndpointUrlGuard;
use App\Services\Ai\Routing\KeyRegistry;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Adds an endpoint the platform will send model calls to, with the key it
 * will send. A reason and a fresh authenticator code, because it stores a
 * secret and points the server at an address.
 */
class StoreEndpointRequest extends StepUpRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'slug' => [
                'required', 'string', 'between:3,40', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('ai_endpoints', 'slug'),
                Rule::notIn($this->reservedSlugs()),
            ],
            'name' => ['required', 'string', 'max:120'],
            'base_url' => ['required', 'string', 'max:500'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_enabled' => ['sometimes', 'boolean'],
            'workspace_requests_per_minute' => ['nullable', 'integer', 'between:1,1000000'],
            'total_requests_per_minute' => ['nullable', 'integer', 'between:1,1000000'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (str_starts_with(Cast::string($this->input('slug')), KeyRegistry::PREFIX)) {
                    $validator->errors()->add('slug', 'That name is reserved for workspace keys.');
                }

                if ($validator->errors()->has('base_url')) {
                    return;
                }

                $problem = resolve(EndpointUrlGuard::class)->problem(Cast::string($this->input('base_url')));

                if ($problem !== null) {
                    $validator->errors()->add('base_url', $problem);
                }
            },
            $this->requireFreshAuthenticatorCode(...),
        ];
    }

    /**
     * Get the provider names an endpoint may not take: the built-in providers and the ones workspaces bring keys for.
     *
     * @return list<string>
     */
    private function reservedSlugs(): array
    {
        return array_values(array_unique(array_map(strval(...), [...array_keys(config()->array('ai.providers', [])), ...array_keys(config()->array('byok.providers', []))])));
    }
}
