<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Override;

/** Validate a change to a super admin's name or allowed addresses. */
final class UpdateSuperAdminRequest extends AdminRequest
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
            'name' => ['sometimes', 'string', 'max:120'],
            'allowed_ips' => ['sometimes', 'nullable', 'array', 'max:50'],
            'allowed_ips.*' => ['string', 'max:64'],
        ];
    }

    /**
     * Get the changes given.
     *
     * @return array{name?: string, allowed_ips?: array<int, string>|null}
     */
    public function changes(): array
    {
        /** @var array{name?: string, allowed_ips?: array<int, string>|null} */
        return $this->validated();
    }
}
