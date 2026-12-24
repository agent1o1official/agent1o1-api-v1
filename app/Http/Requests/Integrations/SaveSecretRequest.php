<?php

declare(strict_types=1);

namespace App\Http\Requests\Integrations;

use App\Models\Integrations\Secret;
use App\Models\Workspaces\Workspace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

/** Validate a secret or variable: an uppercase key, unique in the workspace. */
final class SaveSecretRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Unique|string>>
     */
    public function rules(): array
    {
        $workspace = $this->route('workspace');
        $secret = $this->route('secret');
        $creating = $this->isMethod('post');

        return [
            'key' => [$creating ? 'required' : 'sometimes', 'string', 'max:100', 'regex:/^[A-Z][A-Z0-9_]*$/', Rule::unique('secrets', 'key')
                ->where('workspace_id', $workspace instanceof Workspace ? $workspace->id : '')
                ->ignore(is_object($secret) && isset($secret->id) ? $secret->id : null)],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'value' => [$creating ? 'required' : 'sometimes', 'string', 'max:10000'],
            'is_secret' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Say what a key may look like, since the default message doesn't.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['key.regex' => 'The key must be uppercase letters, digits and underscores, starting with a letter (for example API_TOKEN).'];
    }

    /**
     * Refuse turning a secret into a readable variable without a new value, so the stored one is never revealed.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $secret = $this->route('secret');

            if ($secret instanceof Secret && $secret->is_secret && $this->has('is_secret') && ! $this->boolean('is_secret') && ! $this->filled('value')) {
                $validator->errors()->add('value', 'Give a new value when turning a secret into a readable variable: the stored one is never revealed.');
            }
        }];
    }

    /**
     * Get the fields to save.
     *
     * @return array{key?: string, description?: ?string, value?: string, is_secret?: bool}
     */
    public function fields(): array
    {
        $fields = [];

        foreach (['key', 'value'] as $key) {
            if ($this->has($key)) {
                $fields[$key] = $this->string($key)->toString();
            }
        }

        if ($this->has('description')) {
            $fields['description'] = $this->filled('description') ? $this->string('description')->toString() : null;
        }

        if ($this->has('is_secret')) {
            $fields['is_secret'] = $this->boolean('is_secret');
        }

        return $fields;
    }
}
