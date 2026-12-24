<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate the full set of a workflow's tags. */
final class SyncWorkflowTagsRequest extends FormRequest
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
            'tag_ids' => ['present', 'array', 'max:50'],
            'tag_ids.*' => ['uuid', Rule::exists('tags', 'id')->where('workspace_id', $workspace instanceof Workspace ? $workspace->id : null)],
        ];
    }
}
