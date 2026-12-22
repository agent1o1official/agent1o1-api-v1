<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Services\Admin\Growth\ReferralFields;
use Override;

/** Validate an email domain to block, given on its own or as an address on it. */
final class ReferralBlockedDomainRequest extends AdminRequest
{
    /** Keep only the domain of an address, in lower case. */
    protected function prepareForValidation(): void
    {
        $this->merge(['domain' => ReferralFields::domain($this->string('domain')->toString())]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return ReferralFields::blockedDomain();
    }
}
