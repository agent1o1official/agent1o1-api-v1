<?php

declare(strict_types=1);

namespace App\Http\Requests\Triggers;

use App\Contracts\Triggers\ChecksTargetConfig;
use App\Models\Triggers\Trigger;
use App\Rules\Triggers\TriggerConfigRules;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Validate changes to a trigger; one owned by a workflow node is edited on the canvas instead. */
final class UpdateTriggerRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $trigger = $this->trigger();

        return TriggerConfigRules::rules($trigger?->workspace_id, Cast::string($this->user()?->getAuthIdentifier()) ?: null, $trigger?->target_type);
    }

    /**
     * Refuse settings changes to a trigger a workflow node owns, and settings that don't fit its target.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->trigger()?->trigger_node_key !== null && ($this->has('config') || $this->has('credential_id'))) {
                $validator->errors()->add('config', 'This trigger is part of the workflow. Edit it on the canvas, then publish.');

                return;
            }

            $trigger = $this->trigger();
            $target = $trigger instanceof Trigger ? resolve(TriggerTargets::class)->find($trigger->target_type) : null;

            if ($trigger instanceof Trigger && $target instanceof ChecksTargetConfig && $this->has('config') && $validator->errors()->isEmpty()) {
                foreach ($target->configErrors($trigger->target_id, $this->array('config')) as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            }
        }];
    }

    /** Get the route's trigger. */
    private function trigger(): ?Trigger
    {
        $trigger = $this->route('trigger');

        return $trigger instanceof Trigger ? $trigger : null;
    }
}
