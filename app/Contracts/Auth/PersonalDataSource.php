<?php

declare(strict_types=1);

namespace App\Contracts\Auth;

use App\Models\Auth\User;

/** One area's share of what a person gets when they download their data: only what is theirs, never a whole team's. */
interface PersonalDataSource
{
    /**
     * Get the area's files, by name without the extension.
     *
     * @return array<string, array<array-key, mixed>>
     */
    public function personalData(User $user): array;
}
