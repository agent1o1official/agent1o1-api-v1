<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models\Discovery;

use App\Http\Requests\Admin\AdminRequest;
use App\Services\Admin\Models\Discovery\DiscoveryFilterRules;
use App\Services\Admin\Models\Discovery\ProviderModelFilter;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Validation\Rule;

/**
 * Saving the list's current filters under a name the team can reuse.
 */
class SaveFilterRequest extends AdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'filters' => ['required', 'array'],
            ...DiscoveryFilterRules::rules('filters.'),
            'filters.sort' => ['sometimes', Rule::in(ProviderModelFilter::SORTS)],
            'filters.direction' => ['sometimes', Rule::in(['asc', 'desc'])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $input = Cast::array($this->validated('filters'));

        return [...DiscoveryFilterRules::normalize($input), ...array_intersect_key($input, ['sort' => true, 'direction' => true])];
    }
}
