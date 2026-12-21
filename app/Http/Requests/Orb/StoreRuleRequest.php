<?php

declare(strict_types=1);

namespace App\Http\Requests\Orb;

use App\Enums\Integrations\ActionEffect;
use App\Enums\Orb\RuleEffect;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Orb\Capabilities\RuleTools;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\In;

/** Validate a rule letting Orb take one action without asking. */
final class StoreRuleRequest extends FormRequest
{
    /**
     * The actions the member's rules can cover, keyed by name, once worked out.
     *
     * @var array<string, ActionEffect>|null
     */
    private ?array $toolEffects = null;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string|Enum|In>>
     */
    public function rules(): array
    {
        return [
            'tool' => ['required', 'string', 'max:255', Rule::in(array_keys($this->toolEffects()))],
            'effect' => ['sometimes', Rule::enum(RuleEffect::class)],
            'description' => ['required', 'string', 'max:1000'],
            'destination' => ['nullable', 'string', 'max:500'],
            'recipients' => ['nullable', 'array', 'max:50'],
            'recipients.*' => ['string', 'max:255'],
        ];
    }

    /**
     * Get the custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['tool.in' => 'Orb has no action by that name here.'];
    }

    /**
     * Get what the chosen action does.
     */
    public function toolEffect(): ?ActionEffect
    {
        return $this->toolEffects()[$this->string('tool')->toString()] ?? null;
    }

    /**
     * Get what each action the member's rules can cover does, keyed by its name.
     *
     * @return array<string, ActionEffect>
     */
    private function toolEffects(): array
    {
        $workspace = $this->route('workspace');
        $user = $this->user();

        return $this->toolEffects ??= $workspace instanceof Workspace && $user instanceof User ? resolve(RuleTools::class)->effects($workspace, $user) : [];
    }
}
