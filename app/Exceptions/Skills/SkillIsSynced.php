<?php

declare(strict_types=1);

namespace App\Exceptions\Skills;

use App\Exceptions\ApiException;

/** Thrown when changing what a repository-synced skill says, which is changed in the repository instead. */
final class SkillIsSynced extends ApiException
{
    public function __construct()
    {
        parent::__construct('This skill is synced from GitHub. Change it in the repository, or disconnect the repository to edit it here.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
