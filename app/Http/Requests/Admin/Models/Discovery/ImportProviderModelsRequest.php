<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models\Discovery;

use App\Http\Requests\Admin\ReasonRequest;
use App\Services\Admin\Models\Discovery\Concerns\ImportOptionRules;
use App\Services\Admin\Models\Discovery\Concerns\SelectsProviderModels;

/**
 * Importing discovered models into the catalog, with the reason every
 * catalog change it makes is audited under.
 */
class ImportProviderModelsRequest extends ReasonRequest
{
    use ImportOptionRules, SelectsProviderModels;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->selectionRules(), ...$this->optionRules()];
    }
}
