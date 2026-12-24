<?php

declare(strict_types=1);

namespace App\Notifications\Auth;

use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** Remind someone who left onboarding unfinished how close they are to a first automation. */
final class FinishOnboarding extends AppNotification
{
    public function __construct(int $stepsLeft)
    {
        parent::__construct(
            type: NotificationType::PlatformMessage,
            title: 'Finish setting up your account',
            body: $stepsLeft === 1 ? 'One step left before your first automation.' : "{$stepsLeft} steps left before your first automation.",
            data: ['steps_left' => $stepsLeft, 'action_url' => '/onboarding'],
        );
    }
}
