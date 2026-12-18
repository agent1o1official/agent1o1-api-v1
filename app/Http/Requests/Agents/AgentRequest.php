<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Data\Agents\AgentSettings;
use App\Enums\Agents\AgentAutonomy;
use App\Enums\Workflows\FolderType;
use App\Models\Agents\Agent;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Ai\Catalog\WorkspaceModelView;
use App\Services\Ai\Routing\SourceId;
use Closure;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
            'slug' => $creating ? ['sometimes', 'nullable', 'string', 'max:60', 'lowercase', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('agents', 'slug')->where('workspace_id', $workspace->id)] : ['prohibited'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:50000'],
            'model_catalog_id' => ['sometimes', 'nullable', 'uuid', function (string $attribute, mixed $value, Closure $fail) use ($workspace): void {
                if (is_string($value) && ! resolve(WorkspaceModels::class)->allows($workspace->id, $value)) {
                    $fail('That model isn\'t available in this workspace.');
                }
            }],
            'autonomy' => ['sometimes', Rule::enum(AgentAutonomy::class)],
            'test_mode' => ['sometimes', 'boolean:strict'],
            'settings' => ['sometimes', 'array:temperature,top_p,max_tokens,max_steps,'.implode(',', AgentSettings::SWITCHES)],
            'settings.temperature' => ['nullable', 'numeric', 'between:0,2'],
            'settings.top_p' => ['nullable', 'numeric', 'between:0,1'],
            'settings.max_tokens' => ['nullable', 'integer', 'between:1,32768'],
            'settings.max_steps' => ['nullable', 'integer', 'min:1', 'max:'.config()->integer('runtime.max_steps')],
            'model_source' => ['sometimes', 'nullable', 'array:source,strict'],
            'model_source.source' => ['required_with:model_source', 'string', 'max:80', $this->sourceIsOffered(...)],
            'model_source.strict' => ['sometimes', 'boolean:strict'],
            ...array_fill_keys(array_map(fn (string $switch): string => "settings.{$switch}", AgentSettings::SWITCHES), ['boolean:strict']),
            'folder_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('folders', 'id')->where(fn (Builder $query): Builder => $query->where('workspace_id', $workspace->id)->where('type', FolderType::Agent->value))],
            'icon' => ['sometimes', 'nullable', 'string', 'max:50'],
            'color' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }

    /** Check the model can run where the agent asks: automatically, on one of the platform's routes, or on the workspace's own key. */
    private function sourceIsOffered(string $attribute, mixed $value, Closure $fail): void
    {
        $agent = $this->route('agent');
        $workspace = $this->route('workspace');
        $user = $this->user();
        $modelId = $this->has('model_catalog_id') ? $this->input('model_catalog_id') : ($agent instanceof Agent ? $agent->model_catalog_id : null);

        $unchanged = $agent instanceof Agent && ($agent->model_source['source'] ?? null) === $value && $agent->model_catalog_id === $modelId;

        if ($value === SourceId::AUTOMATIC || $unchanged || ! $workspace instanceof Workspace || ! $user instanceof User) {
            return;
        }

        $model = is_string($modelId) ? ModelCatalog::query()->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)])->find($modelId) : null;
        $sources = $model instanceof ModelCatalog ? WorkspaceModelView::forMember($workspace->id, $user->id, canChooseSource: true)->sources($model) : [];

        if (array_find($sources, fn (array $source): bool => $source['id'] === $value && $source['is_available']) === null) {
            $fail('Pick a model for the agent first, then one of the sources offered for it.');
        }
    }
}
