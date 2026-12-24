<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Admin\AlertSeverity;
use App\Models\Admin\AlertRule;
use App\Services\Admin\Alerts\AlertRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Override;

/** Validate a change to an alert rule: on or off, loudness, cooldown, thresholds or a snooze. */
final class AlertRuleRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [
            'enabled' => ['sometimes', 'boolean'],
            'severity' => ['sometimes', Rule::enum(AlertSeverity::class)],
            'cooldown_minutes' => ['sometimes', 'integer', 'min:1', 'max:10080'],
            'config' => ['sometimes', 'array'],
            'config.*' => ['numeric', 'min:0'],
            'snoozed_until' => ['sometimes', 'nullable', 'date', 'after:now'],
        ];
    }

    /**
     * Refuse a threshold the rule does not have, so a typo is not saved and silently ignored.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $rule = $this->route('rule');
            $config = $this->input('config');

            if (! $rule instanceof AlertRule || ! is_array($config)) {
                return;
            }

            $allowed = resolve(AlertRules::class)->tunableKeys($rule);

            foreach (array_keys($config) as $key) {
                if (! in_array($key, $allowed, true)) {
                    $validator->errors()->add("config.{$key}", "[{$key}] is not a setting of this rule. Allowed: ".($allowed === [] ? 'none' : implode(', ', $allowed)).'.');
                }
            }
        }];
    }

    /**
     * Get the changes given.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        return $this->validated();
    }
}
