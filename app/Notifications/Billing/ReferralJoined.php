<?php

declare(strict_types=1);

namespace App\Notifications\Billing;

use App\Enums\Notifications\NotificationType;
use App\Models\Auth\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Str;

/** Tell a member that someone joined with their link, by first name only. */
final class ReferralJoined extends AppNotification
{
    public function __construct(User $joined)
    {
        parent::__construct(
            type: NotificationType::ReferralJoined,
            title: Str::before(trim($joined->name), ' ').' joined with your link',
            body: 'You\'ll get your reward once they have met its terms.',
        );
    }
}
