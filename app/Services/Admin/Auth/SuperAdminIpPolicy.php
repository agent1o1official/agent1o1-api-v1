<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use App\Models\Admin\SuperAdmin;
use App\Services\Integrations\Nodes\Cast;
use Symfony\Component\HttpFoundation\IpUtils;

/** Where a super admin may connect from: a global allowlist checked before sign-in, and an optional list per account on top; an empty list restricts nothing. */
final readonly class SuperAdminIpPolicy
{
    /** Determine whether the global list allows an address. */
    public function allowsGlobally(?string $ip): bool
    {
        return $this->matches($ip, Cast::strings(config()->array('super_admin_security.allowed_ips', [])));
    }

    /** Determine whether an account's own list allows an address. */
    public function allowsAccount(SuperAdmin $admin, ?string $ip): bool
    {
        return $this->matches($ip, $admin->allowed_ips ?? []);
    }

    /**
     * Match an address against a list of addresses and ranges.
     *
     * @param  list<string>  $allowed
     */
    private function matches(?string $ip, array $allowed): bool
    {
        return $allowed === [] || ($ip !== null && IpUtils::checkIp($ip, $allowed));
    }
}
