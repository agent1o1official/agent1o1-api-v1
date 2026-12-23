<?php

declare(strict_types=1);

namespace App\Http\Requests\Triggers;

use App\Contracts\Triggers\ChecksTargetConfig;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Triggers\Trigger;
use App\Rules\Triggers\TriggerConfigRules;
use App\Rules\Triggers\TriggerReader;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Validate changes to a trigger; one owned by a workflow node is edited on the canvas instead. */
final class UpdateTriggerRequest extends FormRequest
{
    /** The settings that say where the account is sent, and what for. */
    private const array DESTINATION_KEYS = ['url', 'method', 'cursor_param', 'node_type', 'node_config'];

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

            if ($trigger instanceof Trigger && $validator->errors()->isEmpty() && $this->sendsHiddenAccount($trigger)) {
                $validator->errors()->add('credential_id', 'This trigger uses someone else\'s account. Pick one of yours to change where it reads.');

                return;
            }

            if ($validator->errors()->isEmpty() && $this->filled('config.node_type') && ! TriggerReader::accepts($this->input('config.node_type'))) {
                $validator->errors()->add('config.node_type', TriggerReader::MESSAGE);

                return;
            }

            $target = $trigger instanceof Trigger ? resolve(TriggerTargets::class)->find($trigger->target_type) : null;

            if ($trigger instanceof Trigger && $target instanceof ChecksTargetConfig && $this->has('config') && $validator->errors()->isEmpty()) {
                foreach ($target->configErrors($trigger->target_id, $this->array('config')) as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            }
        }];
    }

    /** Determine whether the change would send an account the user can't use somewhere new. */
    private function sendsHiddenAccount(Trigger $trigger): bool
    {
        $nodeType = $this->has('config') ? $this->input('config.node_type') : ($trigger->config['node_type'] ?? null);
        $moves = $this->has('config') && array_any(self::DESTINATION_KEYS, fn (string $key): bool => $this->input("config.{$key}") != ($trigger->config[$key] ?? null));
        $dropsAccount = is_string($nodeType) && $trigger->credential_id !== null && $this->has('credential_id') && $this->input('credential_id') === null;
        $user = $this->user();

        if ((! $moves && ! $dropsAccount) || ! $user instanceof User) {
            return false;
        }

        $id = ($this->has('credential_id') ? $this->input('credential_id') : $trigger->credential_id)
            ?? ($this->has('config') ? $this->input('config.node_config.credential_id') : data_get($trigger->config, 'node_config.credential_id'));

        if (is_string($id) && $id !== '') {
            return ConnectorCredential::query()->find($id)?->isVisibleTo($trigger->workspace, $user) !== true;
        }

        // A reader that names no account uses its owner's own.
        $owner = $trigger->actingUser();

        return is_string($nodeType) && $owner instanceof User && $owner->id !== $user->id
            && ConnectorCredential::query()->where('workspace_id', $trigger->workspace_id)->where('scope', ConnectorCredentialScope::Personal)->where('created_by', $owner->id)->exists();
    }

    /** Get the route's trigger. */
    private function trigger(): ?Trigger
    {
        $trigger = $this->route('trigger');

        return $trigger instanceof Trigger ? $trigger : null;
    }
}
