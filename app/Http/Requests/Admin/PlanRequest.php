<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Billing\BillingInterval;
use App\Models\Billing\Plan;
use Illuminate\Validation\Rule;
use Override;

/** Validate a plan's details; when creating, a name, slug and prices too. */
final class PlanRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $plan = $this->route('plan');
        $creating = ! $plan instanceof Plan;
        $required = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:80'],
            'slug' => [$required, 'string', 'max:60', 'alpha_dash', Rule::unique('plans', 'slug')->ignore($creating ? null : $plan->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'tier' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'credits_monthly' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'limits' => ['sometimes', 'array'],
            'limits.*' => ['nullable', 'numeric', 'min:-1'],
            'features' => ['sometimes', 'array'],
            'features.*' => ['boolean'],
            'enabled_intervals' => ['sometimes', 'nullable', 'array'],
            'enabled_intervals.*' => [Rule::enum(BillingInterval::class)],
            'trial_days' => ['sometimes', 'integer', 'min:0', 'max:90'],
            'badge' => ['sometimes', 'nullable', 'string', 'max:40'],
            'is_public' => ['sometimes', 'boolean'],
            'price_monthly' => [$creating ? 'sometimes' : 'prohibited', 'integer', 'min:0', 'max:10000000'],
            'price_quarterly' => [$creating ? 'sometimes' : 'prohibited', 'integer', 'min:0', 'max:10000000'],
            'price_yearly' => [$creating ? 'sometimes' : 'prohibited', 'integer', 'min:0', 'max:10000000'],
            'price_lifetime' => [$creating ? 'sometimes' : 'prohibited', 'integer', 'min:0', 'max:10000000'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Get the details given.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        /** @var array<string, mixed> */
        return $this->safe()->except('reason');
    }
}
