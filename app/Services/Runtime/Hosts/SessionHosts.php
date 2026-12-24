<?php

declare(strict_types=1);

namespace App\Services\Runtime\Hosts;

use App\Contracts\Runtime\SessionHost;
use App\Exceptions\Runtime\UnknownSessionHost;
use App\Models\Runtime\Session;
use Illuminate\Container\Attributes\Singleton;

/** Know the hosts runtime sessions belong to. */
#[Singleton]
final class SessionHosts
{
    /** @var array<string, SessionHost> */
    private array $hosts = [];

    /** Register a host. */
    public function register(SessionHost $host): void
    {
        $this->hosts[$host->key()] = $host;
    }

    /** Get a session's host. */
    public function for(Session $session): SessionHost
    {
        return $this->hosts[$session->host] ?? throw new UnknownSessionHost($session->host);
    }
}
