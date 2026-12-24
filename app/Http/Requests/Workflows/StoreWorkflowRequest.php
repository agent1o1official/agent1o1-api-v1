<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Enums\Workflows\FolderType;
use App\Models\Workspaces\Workspace;
use App\Rules\Workflows\WorkspaceFolder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a new workflow. */
final class StoreWorkflowRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $workspace = $this->route('workspace');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash', Rule::unique('workflows', 'slug')->where('workspace_id', $workspace instanceof Workspace ? $workspace->id : null)],
            'description' => ['nullable', 'string'],
            'folder_id' => ['nullable', 'uuid', WorkspaceFolder::of($workspace, FolderType::Workflow)],
        ];
    }
}
