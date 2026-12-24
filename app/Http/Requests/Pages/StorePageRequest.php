<?php

declare(strict_types=1);

namespace App\Http\Requests\Pages;

use App\Models\Workspaces\Workspace;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate making a page for one of the workspace's Playbooks. */
final class StorePageRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var Workspace $workspace */
        $workspace = $this->route('workspace');

        return [
            'workflow_id' => ['required', 'uuid', Rule::exists('workflows', 'id')->where(fn (Builder $query): Builder => $query->where('workspace_id', $workspace->id)->whereNull('deleted_at'))],
            'name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
