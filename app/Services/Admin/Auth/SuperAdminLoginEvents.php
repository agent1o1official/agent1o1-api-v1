<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use App\Enums\Admin\SuperAdminAuthEvent;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminLoginEvent;
use Illuminate\Support\Str;

/** Write a super admin's sign-in history; the email is kept for attempts that matched no account, so a spray of guesses stays visible. */
final readonly class SuperAdminLoginEvents
{
    /**
     * Record one event.
     *
     * @param  array<string, mixed>  $context
     */
    public function record(SuperAdminAuthEvent $event, ?SuperAdmin $admin, ?string $email = null, array $context = []): SuperAdminLoginEvent
    {
        $request = request();

        return SuperAdminLoginEvent::query()->create([
            'super_admin_id' => $admin?->id,
            'email_attempted' => $admin instanceof SuperAdmin ? null : $email,
            'event' => $event->value,
            'context' => $context === [] ? null : $context,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
        ]);
    }
}
