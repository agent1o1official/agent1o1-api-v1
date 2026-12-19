<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Admin\AlertSeverity;
use Illuminate\Validation\Rule;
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
     * Get the changes given.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        return $this->validated();
    }
}
