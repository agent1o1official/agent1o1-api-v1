<?php

declare(strict_types=1);

namespace App\Events\Auth;

use App\Enums\Auth\OnboardingStep;
use App\Models\Auth\User;

/** Raised when a new member gets through or puts off an onboarding step, finishes onboarding, or hides it. */
final readonly class OnboardingMoved
{
    public const string STEP_COMPLETED = 'step_completed';

    public const string STEP_SKIPPED = 'step_skipped';

    public const string COMPLETED = 'completed';

    public const string DISMISSED = 'dismissed';

    /** Create a new event instance. */
    public function __construct(public User $user, public string $what, public ?OnboardingStep $step = null) {}
}
