<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models\Discovery;

use App\Http\Requests\Admin\ReasonRequest;
use App\Services\Admin\Models\Discovery\Concerns\SelectsProviderModels;

/**
 * Hiding staged models from the available list, or bringing them back.
 */
class IgnoreProviderModelsRequest extends ReasonRequest
{
    use SelectsProviderModels;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->selectionRules()];
    }
}
