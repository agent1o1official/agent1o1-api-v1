<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Models\Discovery;

use App\Http\Requests\Admin\ReasonRequest;
use App\Models\Admin\ProviderListing;
use App\Services\Admin\Models\Discovery\ProviderModelGoLive;
use Closure;

/**
 * Taking a few staged models live in one step: import, route on, model on.
 */
class GoLiveRequest extends ReasonRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'ids' => ['required', 'array', 'min:1', 'max:'.ProviderModelGoLive::MAX_MODELS, function (string $attribute, mixed $value, Closure $fail): void {
                $ids = array_values(array_unique(array_filter((array) $value, is_string(...))));

                if (count($ids) !== count((array) $value) || ProviderListing::query()->whereKey($ids)->count() !== count($ids)) {
                    $fail('Every id must be a staged provider model, listed once.');
                }
            }],
            'ids.*' => ['uuid'],
        ];
    }
}
