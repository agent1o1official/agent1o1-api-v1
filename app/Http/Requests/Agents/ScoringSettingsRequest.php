<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Models\Workspaces\Workspace;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Integrations\Nodes\Cast;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate what conversations are scored on. */
final class ScoringSettingsRequest extends FormRequest
{
    private const string KEY = 'regex:/^[a-z][a-z0-9_]{0,63}$/';

    /** The kinds of value a data point can hold. */
    public const array DATA_TYPES = ['string', 'boolean', 'integer', 'number'];

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Workspace $workspace */
        $workspace = $this->route('workspace');

        return [
            'enabled' => ['sometimes', 'boolean:strict'],
            'sentiment_affects_grade' => ['sometimes', 'boolean:strict'],
            'sentiment_enabled' => ['sometimes', 'boolean:strict'],
            'sentiment_guidance' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'criteria' => ['sometimes', 'array', 'max:30'],
            'criteria.*.key' => ['required', 'string', 'distinct', self::KEY],
            'criteria.*.name' => ['required', 'string', 'max:255'],
            'criteria.*.description' => ['required', 'string', 'max:2000'],
            'criteria.*.alert' => ['sometimes', 'boolean:strict'],
            'tags' => ['sometimes', 'array', 'max:50'],
            'tags.*.name' => ['required', 'string', 'distinct', 'max:64'],
            'tags.*.description' => ['required', 'string', 'max:500'],
            'data_points' => ['sometimes', 'array', 'max:40'],
            'data_points.*.key' => ['required', 'string', 'distinct', self::KEY],
            'data_points.*.name' => ['required', 'string', 'max:255'],
            'data_points.*.description' => ['required', 'string', 'max:500'],
            'data_points.*.data_type' => ['sometimes', Rule::in(self::DATA_TYPES)],
            'model_catalog_id' => ['sometimes', 'nullable', 'uuid', 'exists:model_catalog,id', function (string $attribute, mixed $value, Closure $fail) use ($workspace): void {
                if (is_string($value) && ! resolve(WorkspaceModels::class)->allows($workspace->id, $value)) {
                    $fail('That model isn\'t available in this workspace.');
                }
            }],
        ];
    }

    /**
     * Get the changes, with every criterion saying whether it alerts and every data point its type.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        $changes = Cast::array($this->validated());

        if (isset($changes['criteria'])) {
            $changes['criteria'] = array_map(fn (array $criterion): array => ['alert' => false, ...$criterion], Cast::rows($changes['criteria']));
        }

        if (isset($changes['data_points'])) {
            $changes['data_points'] = array_map(fn (array $point): array => ['data_type' => 'string', ...$point], Cast::rows($changes['data_points']));
        }

        return $changes;
    }
}
