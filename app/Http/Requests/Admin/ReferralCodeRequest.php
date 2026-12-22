<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Services\Admin\Growth\ReferralFields;
use Override;

/** Validate a change to someone's referral code: its words, whether it works, and the terms of a partner deal. */
final class ReferralCodeRequest extends ReasonRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [...parent::rules(), ...ReferralFields::code()];
    }
}
