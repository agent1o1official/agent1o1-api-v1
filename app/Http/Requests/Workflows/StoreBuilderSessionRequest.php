<?php

declare(strict_types=1);

namespace App\Http\Requests\Workflows;

use App\Enums\Workflows\BuilderMessageMode;
use App\Models\Workspaces\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate starting a builder session, optionally on a workflow and with a first message. */
final class StoreBuilderSessionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $workspace = $this->route('workspace');
        $workspaceId = $workspace instanceof Workspace ? $workspace->id : '';

        return [
            'title' => ['nullable', 'string', 'max:255'],
            'workflow_id' => ['nullable', 'uuid', Rule::exists('workflows', 'id')->where('workspace_id', $workspaceId)->whereNull('deleted_at')->where('is_internal', false)],
            'prompt' => ['nullable', 'string', 'max:10000'],
            'mode' => ['nullable', Rule::enum(BuilderMessageMode::class)],
            'model_catalog_id' => ['nullable', 'uuid', Rule::exists('model_catalog', 'id')->where('is_active', true)->where('is_internal', false)],
        ];
    }
}
