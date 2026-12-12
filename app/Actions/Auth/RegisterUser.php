<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\Registration;
use App\Data\Auth\SignedIn;
use App\Enums\Auth\AuthEvent;
use App\Models\Auth\User;
use App\Services\Auth\Tokens\TokenIssuer;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;

/** Create an account and sign it in. */
final readonly class RegisterUser
{
    public function __construct(
        private TokenIssuer $tokens,
        private RecordAuthEvent $recordAuthEvent,
    ) {}

    /**
     * Create the account and its first tokens together.
     *
     * If the tokens can't be issued, no account is left behind to block a retry.
     */
    public function handle(Registration $registration): SignedIn
    {
        $signedIn = DB::transaction(function () use ($registration): SignedIn {
            $user = User::query()->create([
                'name' => $registration->name,
                'email' => User::normalizeEmail($registration->email),
                'password' => $registration->password,
            ]);

            return new SignedIn($user, $this->tokens->forPassword($user->email, $registration->password));
        });

        $this->recordAuthEvent->handle(AuthEvent::Registered, $signedIn->user);

        event(new Registered($signedIn->user));

        return $signedIn;
    }
}
