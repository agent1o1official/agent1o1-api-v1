<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\Admin\SuperAdminRole;
use Illuminate\Validation\Rule;
use Override;

/** Validate a new super admin account. */
final class StoreSuperAdminRequest extends StepUpRequest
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
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('super_admins', 'email')],
            'role' => ['required', Rule::enum(SuperAdminRole::class)],
            'allowed_ips' => ['sometimes', 'nullable', 'array', 'max:50'],
            'allowed_ips.*' => ['string', 'max:64'],
        ];
    }
}
