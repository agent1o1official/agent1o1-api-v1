<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\Auth\User;
use App\Services\Auth\ConfirmationCodes;
use Illuminate\Validation\ValidationException;

/** Email a confirmation code to someone who has no password to give. */
final readonly class SendConfirmationCode
{
    public function __construct(
        private ConfirmationCodes $codes,
    ) {}

    /**
     * Send the code; an account with a password confirms with that instead.
     *
     * @throws ValidationException
     */
    public function handle(User $user): void
    {
        if ($user->has_password) {
            throw ValidationException::withMessages(['confirmation_code' => 'Confirm with your password instead.']);
        }

        $this->codes->send($user);
    }
}
