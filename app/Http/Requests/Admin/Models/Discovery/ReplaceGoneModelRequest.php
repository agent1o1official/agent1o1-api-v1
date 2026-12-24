<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models\Discovery;

use App\Http\Requests\Admin\ReasonRequest;
use Illuminate\Validation\Rule;

/**
 * Swapping a gone model's route for the same model at another provider.
 */
class ReplaceGoneModelRequest extends ReasonRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'replacement_id' => ['required', 'uuid', Rule::exists('provider_models', 'id')]];
    }
}
