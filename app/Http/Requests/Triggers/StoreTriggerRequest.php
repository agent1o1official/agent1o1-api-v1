<?php

declare(strict_types=1);

namespace App\Http\Requests\Triggers;

use App\Contracts\Triggers\ChecksTargetConfig;
use App\Data\Triggers\TriggerPreset;
use App\Enums\Triggers\TriggerType;
use App\Models\Workspaces\Workspace;
use App\Rules\Triggers\TriggerConfigRules;
use App\Rules\Triggers\TriggerReader;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Validate a new trigger: what it starts, how it fires, and its settings. */
final class StoreTriggerRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'target_type' => ['required', 'string', Rule::in(resolve(TriggerTargets::class)->types())],
            'target_id' => ['required', 'uuid'],
            'type' => ['required', Rule::enum(TriggerType::class)],
            'preset' => ['nullable', 'string', Rule::in(array_map(fn (TriggerPreset $preset): string => $preset->key, TriggerPreset::all()))],
            ...TriggerConfigRules::rules($this->workspace()?->id, Cast::string($this->user()?->getAuthIdentifier()) ?: null, $this->string('target_type')->toString()),
            'config.node_type' => ['nullable', 'string', 'max:128', new TriggerReader],
        ];
    }

    /**
     * Check the target is in this workspace, so a trigger can't start another tenant's work, and that its settings fit the target.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $workspace = $this->workspace();
            $target = resolve(TriggerTargets::class)->find($this->string('target_type')->toString());

            if ($validator->errors()->isNotEmpty() || ! $workspace instanceof Workspace || $target === null) {
                return;
            }

            if (! $target->exists($workspace, $this->string('target_id')->toString())) {
                $validator->errors()->add('target_id', 'The selected target id is invalid.');

                return;
            }

            if ($target instanceof ChecksTargetConfig) {
                foreach ($target->configErrors($this->string('target_id')->toString(), $this->array('config')) as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            }
        }];
    }

    /** Get the route's workspace. */
    private function workspace(): ?Workspace
    {
        $workspace = $this->route('workspace');

        return $workspace instanceof Workspace ? $workspace : null;
    }
}
