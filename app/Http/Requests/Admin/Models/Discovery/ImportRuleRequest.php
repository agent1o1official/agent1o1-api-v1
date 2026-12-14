<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models\Discovery;

use App\Http\Requests\Admin\ReasonRequest;
use App\Services\Admin\Models\Discovery\Concerns\ImportOptionRules;
use App\Services\Admin\Models\Discovery\DiscoveryFilterRules;
use App\Services\Integrations\Nodes\Cast;

/**
 * An auto-import rule: which new models (the list's filters) and how they
 * go in (the import options; a rule never switches routes on). Asking it to
 * import prices needs the `models.prices` ability, like an import does.
 */
class ImportRuleRequest extends ReasonRequest
{
    use ImportOptionRules;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            ...parent::rules(),
            'name' => [$presence, 'string', 'min:3', 'max:120'],
            'filter' => [$presence, 'array'],
            ...DiscoveryFilterRules::rules('filter.'),
            ...$this->optionRules(),
            'is_enabled' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function ruleData(): array
    {
        $data = [];

        if ($this->has('name')) {
            $data['name'] = Cast::string($this->validated('name'));
        }

        if ($this->has('filter')) {
            $data['filter'] = DiscoveryFilterRules::normalize(Cast::array($this->validated('filter')));
            unset($data['filter']['status']);
        }

        if ($this->has('options') || $this->isMethod('POST')) {
            $data['options'] = array_diff_key($this->options(), ['enable_routes' => true, 'slugs' => true]);
        }

        if ($this->has('is_enabled')) {
            $data['is_enabled'] = $this->boolean('is_enabled');
        }

        return $data;
    }
}
