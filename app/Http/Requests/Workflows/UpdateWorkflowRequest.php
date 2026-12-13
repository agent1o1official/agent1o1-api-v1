<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Enums\Workflows\FolderType;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Rules\Workflows\WorkspaceFolder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate changes to a workflow's details. */
final class UpdateWorkflowRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $workspace = $this->route('workspace');
        $workflow = $this->route('workflow');

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', 'alpha_dash', Rule::unique('workflows', 'slug')->where('workspace_id', $workspace instanceof Workspace ? $workspace->id : null)->ignore($workflow instanceof Workflow ? $workflow->id : null)],
            'description' => ['sometimes', 'nullable', 'string'],
            'allow_slack_runs' => ['sometimes', 'boolean'],
            'folder_id' => ['sometimes', 'nullable', 'uuid', WorkspaceFolder::of($workspace, FolderType::Workflow)],
        ];
    }
}
