<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Billing\ReferralProgram;
use App\Services\Admin\Growth\ReferralFields;
use Override;

/** Validate a referral programme's dates, hold and limits. */
final class ReferralProgramRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return ReferralFields::program(isNew: ! $this->route('program') instanceof ReferralProgram);
    }
}
