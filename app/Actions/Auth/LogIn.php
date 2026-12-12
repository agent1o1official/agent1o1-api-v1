<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\SignedIn;
use App\Models\Auth\User;
use App\Services\Auth\Tokens\TokenIssuer;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Sign a user in with their email and password. */
final readonly class LogIn
{
    public function __construct(
        private TokenIssuer $tokens,
    ) {}

    /**
     * Check the password and issue tokens.
     *
     * @throws ValidationException
     */
    public function handle(string $email, string $password): SignedIn
    {
        $email = User::normalizeEmail($email);

        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        return new SignedIn($user, $this->tokens->forPassword($email, $password));
    }
}
