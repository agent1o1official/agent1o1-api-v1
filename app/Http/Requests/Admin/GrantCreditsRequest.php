<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Override;

/** Validate credits given to or taken from a workspace: capped, and needing a fresh code. */
final class GrantCreditsRequest extends StepUpRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [...parent::rules(), 'credits' => ['required', 'integer', 'min:1', 'max:'.config()->integer('super_admin_security.limits.credit_grant_max')], 'expires_at' => ['nullable', 'date', 'after:now']];
    }
}
