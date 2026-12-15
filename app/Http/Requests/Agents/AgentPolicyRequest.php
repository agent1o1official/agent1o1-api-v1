<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Enums\Agents\AgentAutonomy;
use App\Enums\Integrations\ActionEffect;
use App\Rules\Agents\ActionRuleConditions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a workspace's limits on its agents; a guardrail can ask or deny, never allow. */
final class AgentPolicyRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'max_autonomy' => ['sometimes', 'nullable', Rule::enum(AgentAutonomy::class)],
            'allow_destructive_on_autopilot' => ['sometimes', 'boolean:strict'],
            'approval_expires_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:43200'],
            'guardrails' => ['sometimes', 'nullable', 'array', 'max:50'],
            'guardrails.*.name' => ['required', 'string', 'max:255'],
            'guardrails.*.then' => ['required', Rule::in(['ask', 'deny'])],
            'guardrails.*.tools' => ['sometimes', 'nullable', 'array', 'max:50'],
            'guardrails.*.tools.*' => ['string', 'max:255'],
            'guardrails.*.effects' => ['sometimes', 'nullable', 'array'],
            'guardrails.*.effects.*' => [Rule::enum(ActionEffect::class)],
            ...ActionRuleConditions::rules('guardrails.*.conditions', withOutcome: false),
        ];
    }
}
