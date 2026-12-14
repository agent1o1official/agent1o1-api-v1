<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use App\Models\Auth\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Who may open the Horizon and Pulse dashboards.
 *
 * Both sit on the web session and know nothing of super admin tokens, so
 * access is decided by network: the request must come from an address in
 * super_admin_security.dashboard_ips, or a signed-in member whose email is
 * allowed. An empty list means nobody, so a deployment that never set it
 * stays closed; local development is always open. Put the dashboards behind
 * a VPN or Cloudflare Access as well: this is the floor, not the whole defence.
 */
final readonly class DashboardAccess
{
    public function __construct(private LocalDevelopmentRequest $local) {}

    /** Determine whether the request may open a dashboard. */
    public function allows(Request $request, ?User $user = null): bool
    {
        if ($this->local->matches($request)) {
            return true;
        }

        if ($user instanceof User && in_array($user->email, config()->array('horizon.allowed_emails', []), true)) {
            return true;
        }

        if (! config()->boolean('super_admin.enabled')) {
            return false;
        }

        /** @var list<string> $allowed */
        $allowed = config()->array('super_admin_security.dashboard_ips', []);
        $ip = $request->ip();

        return $allowed !== [] && $ip !== null && IpUtils::checkIp($ip, $allowed);
    }
}
