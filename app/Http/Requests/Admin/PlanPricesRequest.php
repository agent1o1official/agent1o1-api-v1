<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Billing\BillingInterval;
use Override;

/** Validate new plan amounts, in cents per interval. */
final class PlanPricesRequest extends StepUpRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $rules = [...parent::rules(), 'prices' => ['required', 'array', 'min:1']];

        foreach (BillingInterval::cases() as $interval) {
            $rules["prices.{$interval->value}"] = ['sometimes', 'integer', 'min:0', 'max:10000000'];
        }

        return $rules;
    }

    /**
     * Get the amounts given.
     *
     * @return array<string, int>
     */
    public function amounts(): array
    {
        $amounts = [];

        foreach (BillingInterval::cases() as $interval) {
            if ($this->has("prices.{$interval->value}")) {
                $amounts[$interval->value] = $this->integer("prices.{$interval->value}");
            }
        }

        return $amounts;
    }
}
