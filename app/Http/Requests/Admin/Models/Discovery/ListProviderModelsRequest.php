<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models\Discovery;

use App\Http\Requests\Admin\AdminRequest;
use App\Services\Admin\Models\Discovery\DiscoveryFilterRules;
use App\Services\Admin\Models\Discovery\ProviderModelFilter;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Validation\Rule;

/**
 * Browsing the staged provider models: the filters, the sort and the page.
 */
class ListProviderModelsRequest extends AdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...DiscoveryFilterRules::rules(),
            'sort' => ['sometimes', Rule::in(ProviderModelFilter::SORTS)],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return [
            ...DiscoveryFilterRules::normalize($this->fields()),
            ...Cast::array($this->safe()->only(['sort', 'direction'])),
        ];
    }
}
