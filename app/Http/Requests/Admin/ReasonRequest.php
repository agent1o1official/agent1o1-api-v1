<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Override;

/** A change that needs a written reason, kept in the audit log. */
class ReasonRequest extends AdminRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:'.config()->integer('super_admin_security.step_up.reason_min_length'), 'max:500']];
    }

    /** Get the reason given. */
    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
