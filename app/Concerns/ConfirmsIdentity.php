<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth\Concerns;

use App\Models\Auth\User;
use App\Services\Auth\ConfirmationCodes;
use Closure;
use Illuminate\Validation\Validator;

/** Ask for the current password, or an emailed code from someone who never chose one. */
trait ConfirmsIdentity
{
    /**
     * Spend the emailed code, only once everything else is valid.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $user = $this->user();

            if (! $user instanceof User || $user->has_password || ! $this->needsIdentity() || $validator->errors()->isNotEmpty()) {
                return;
            }

            if (! resolve(ConfirmationCodes::class)->consume($user, $this->string('confirmation_code')->toString())) {
                $validator->errors()->add('confirmation_code', 'The confirmation code is invalid or has expired.');
            }
        }];
    }

    /** Determine whether this request changes something that needs confirming. */
    protected function needsIdentity(): bool
    {
        return true;
    }

    /**
     * Get the rules for whichever proof the user can give.
     *
     * @return array<string, list<string>>
     */
    protected function identityRules(): array
    {
        $user = $this->user();

        if (! $this->needsIdentity() || ! $user instanceof User) {
            return [];
        }

        return $user->has_password
            ? ['current_password' => ['required', 'string', 'current_password:api']]
            : ['confirmation_code' => ['required', 'string']];
    }
}
