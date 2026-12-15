<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Data\Agents\AgentSettings;
use App\Enums\Agents\AgentAutonomy;
use App\Enums\Workflows\FolderType;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Catalog\WorkspaceModels;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate an agent's settings: required when making one, each optional when changing it. */
final class AgentRequest extends FormRequest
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
        $creating = $this->isMethod('POST');

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:50000'],
            'model_catalog_id' => ['sometimes', 'nullable', 'uuid', function (string $attribute, mixed $value, Closure $fail) use ($workspace): void {
                if (is_string($value) && ! resolve(WorkspaceModels::class)->allows($workspace->id, $value)) {
                    $fail('That model isn\'t available in this workspace.');
                }
            }],
            'autonomy' => ['sometimes', Rule::enum(AgentAutonomy::class)],
            'test_mode' => ['sometimes', 'boolean:strict'],
            'settings' => ['sometimes', 'array:temperature,'.implode(',', AgentSettings::SWITCHES)],
            'settings.temperature' => ['nullable', 'numeric', 'between:0,2'],
            ...array_fill_keys(array_map(fn (string $switch): string => "settings.{$switch}", AgentSettings::SWITCHES), ['boolean:strict']),
            'folder_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('folders', 'id')->where(fn (Builder $query): Builder => $query->where('workspace_id', $workspace->id)->where('type', FolderType::Agent->value))],
            'icon' => ['sometimes', 'nullable', 'string', 'max:50'],
            'color' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }
}
