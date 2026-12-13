<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Billing\CreditPackDefinition;
use Illuminate\Validation\Rule;
use Override;

/** Validate a credit pack on sale. */
final class CreditPackRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        $pack = $this->route('pack');
        $required = $pack instanceof CreditPackDefinition ? 'sometimes' : 'required';

        return [
            'key' => [$required, 'string', 'max:40', 'alpha_dash', Rule::unique('credit_pack_definitions', 'key')->ignore($pack instanceof CreditPackDefinition ? $pack->id : null)],
            'label' => [$required, 'string', 'max:80'],
            'credits' => [$required, 'integer', 'min:1', 'max:100000000'],
            'price_cents' => [$required, 'integer', 'min:50', 'max:10000000'],
            'badge' => ['sometimes', 'nullable', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ];
    }

    /**
     * Get the details given.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->validated();
    }
}
