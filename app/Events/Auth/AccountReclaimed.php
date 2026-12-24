<?php

declare(strict_types=1);

namespace App\Events\Auth;

use App\Models\Auth\User;

/** An account nobody had verified was handed to its mailbox's owner; whoever made it may have left ways back in. */
final readonly class AccountReclaimed
{
    public function __construct(public User $user) {}
}
