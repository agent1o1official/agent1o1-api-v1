<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

use App\Exceptions\ApiException;

/** An onboarding step that can't be taken yet, such as finishing without a workspace. */
final class OnboardingRefused extends ApiException
{
    /** Get the HTTP status. */
    public function status(): int
    {
        return 422;
    }
}
