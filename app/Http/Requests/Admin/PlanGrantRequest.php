<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Billing\PlanGrantSource;
use Illuminate\Validation\Rule;
use Override;

/** Validate comped plan time. */
final class PlanGrantRequest extends StepUpRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'plan_id' => ['required', 'uuid', Rule::exists('plans', 'id')],
            'expires_at' => ['required', 'date', 'after:now'],
            'source' => ['nullable', Rule::in([PlanGrantSource::Manual->value, PlanGrantSource::Promo->value])],
        ];
    }
}
