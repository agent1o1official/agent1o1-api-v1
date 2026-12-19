<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Models\Workflows\Tag;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a tag's name and colour; a name is unique in its workspace. */
final class TagRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $workspace = $this->route('workspace');
        $tag = $this->route('tag');

        return [
            'name' => [$tag instanceof Tag ? 'sometimes' : 'required', 'string', 'max:100', Rule::unique('tags', 'name')->where('workspace_id', $workspace instanceof Workspace ? $workspace->id : null)->ignore($tag instanceof Tag ? $tag->id : null)],
            'color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }
}
