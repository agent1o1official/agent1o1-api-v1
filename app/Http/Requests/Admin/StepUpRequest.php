<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Auth\SuperAdminTwoFactor;
use Illuminate\Validation\Validator;
use Override;

/** A sensitive change: it needs a written reason, kept in the audit log, and a fresh authenticator code, so a stolen session alone can't make it. */
class StepUpRequest extends ReasonRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return [...parent::rules(), 'totp_code' => ['required', 'string']];
    }

    /**
     * Get the checks that run after validation.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [$this->requireFreshAuthenticatorCode(...)];
    }

    /** Add an error unless the request carries a valid authenticator code; skipped while other fields are invalid, so a typo elsewhere doesn't use up a code. */
    protected function requireFreshAuthenticatorCode(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $admin = $this->user('super-admin');

        if (! $admin instanceof SuperAdmin || ! resolve(SuperAdminTwoFactor::class)->verifyTotp($admin, $this->string('totp_code')->toString())) {
            $validator->errors()->add('totp_code', 'The two-factor code is invalid.');
        }
    }
}
