<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models\Discovery;

use App\Http\Requests\Admin\ReasonRequest;

/**
 * Marking price changes as looked at.
 */
class AcknowledgePriceChangesRequest extends ReasonRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['uuid']];
    }
}
