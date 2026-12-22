<?php

declare(strict_types=1);

namespace App\Http\Requests\Agents;

use App\Enums\Agents\AgentToolKind;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentTool;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Skills\Skill;
use App\Models\Workflows\Workflow;
use App\Rules\Agents\ActionRuleConditions;
use App\Services\Integrations\Registry\NodeRegistry;
use Closure;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validate a tool on an agent's draft: what it names must exist in the workspace, and an app step's account must be the team's or the editor's own. */
final class AgentToolRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'kind' => [$creating ? 'required' : 'prohibited', Rule::enum(AgentToolKind::class)],
            'ref' => [$creating ? 'required' : 'prohibited', 'string', 'max:255', $this->refExists(...)],
            'config' => ['sometimes', 'nullable', 'array'],
            'config.credential_id' => ['sometimes', 'nullable', 'uuid', $this->ownAccount(...)],
            'config.mode' => ['sometimes', function (string $attribute, mixed $value, Closure $fail): void {
                $tool = $this->route('tool');
                $kind = $tool instanceof AgentTool ? $tool->kind : AgentToolKind::tryFrom($this->string('kind')->toString());

                if ($kind === AgentToolKind::Knowledge && ! in_array($value, ['search', 'always'], true)) {
                    $fail('Knowledge is either searched when needed (search) or always known (always).');
                }
            }],
            'exposed_fields' => ['sometimes', 'nullable', 'array'],
            'exposed_fields.*' => ['string', 'max:255'],
            'rule' => ['sometimes', 'nullable', 'array:mode,conditions,limit,approvers'],
            'rule.approvers' => ['sometimes', 'nullable', 'array', 'max:20'],
            'rule.approvers.*' => ['string', 'distinct', 'regex:/^(user:[0-9a-f-]{36}|role:(owner|admin|editor|member|viewer))$/'],
            'rule.mode' => ['sometimes', 'nullable', Rule::in(ActionRuleConditions::OUTCOMES)],
            'rule.limit' => ['sometimes', 'nullable', 'array:max,per,then'],
            'rule.limit.max' => ['required_with:rule.limit', 'integer', 'min:1', 'max:100000'],
            'rule.limit.per' => ['required_with:rule.limit', Rule::in(['minute', 'hour', 'day'])],
            'rule.limit.then' => ['required_with:rule.limit', Rule::in(['ask', 'deny'])],
            ...ActionRuleConditions::rules('rule.conditions', withOutcome: true),
        ];
    }

    /** Check what the tool names exists in the workspace. */
    private function refExists(string $attribute, mixed $value, Closure $fail): void
    {
        /** @var Agent $agent */
        $agent = $this->route('agent');
        $ref = is_string($value) ? $value : '';

        $exists = match (AgentToolKind::tryFrom($this->string('kind')->toString())) {
            AgentToolKind::Node => resolve(NodeRegistry::class)->has($ref),
            AgentToolKind::Playbook => Workflow::query()->where('workspace_id', $agent->workspace_id)->whereKey($ref)->exists(),
            AgentToolKind::Skill => Skill::query()->where('workspace_id', $agent->workspace_id)->visibleTo($this->user() instanceof User ? $this->user() : null, $agent->workspace)->whereKey($ref)->exists(),
            AgentToolKind::Subagent => $ref !== $agent->id && Agent::query()->where('workspace_id', $agent->workspace_id)->whereKey($ref)->exists(),
            AgentToolKind::Knowledge => $ref !== '',
            null => true,
        };

        if (! $exists) {
            $fail('That isn\'t something this agent can use.');
        }
    }

    /** Check an app step's account is the team's or the editor's own. */
    private function ownAccount(string $attribute, mixed $value, Closure $fail): void
    {
        /** @var Agent $agent */
        $agent = $this->route('agent');
        $userId = $this->user()?->getAuthIdentifier();

        $usable = ConnectorCredential::query()->where('workspace_id', $agent->workspace_id)->whereKey(is_string($value) ? $value : '')
            ->where(fn (Builder $query) => $query->where('scope', ConnectorCredentialScope::Team)->orWhere('created_by', $userId))
            ->exists();

        if (! $usable) {
            $fail('Pick a team account or one of your own.');
        }
    }
}
