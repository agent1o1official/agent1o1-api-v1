<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Auth\SuperAdminTwoFactor;
use Illuminate\Validation\Validator;
use Override;

/** A sensitive change: it needs a written reason, kept in the audit log, and a fresh authenticator code, so a stolen session alone can't make it. */
class StepUpRequest extends AdminRequest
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
            'reason' => ['required', 'string', 'min:'.config()->integer('super_admin_security.step_up.reason_min_length'), 'max:500'],
            'totp_code' => ['required', 'string'],
        ];
    }

    /**
     * Get the checks that run after validation.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $admin = $this->user('super-admin');

            if (! $admin instanceof SuperAdmin || ! resolve(SuperAdminTwoFactor::class)->verifyTotp($admin, $this->string('totp_code')->toString())) {
                $validator->errors()->add('totp_code', 'The two-factor code is invalid.');
            }
        }];
    }

    /** Get the reason given. */
    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
