<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models\Discovery;

use App\Http\Requests\Admin\ReasonRequest;
use Illuminate\Validation\Rule;

/**
 * Putting one route of a catalog entry first, from the compare view.
 */
class MakeRouteFirstRequest extends ReasonRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'route_id' => ['required', 'uuid', Rule::exists('model_routes', 'id')]];
    }
}
