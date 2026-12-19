<?php

declare(strict_types=1);

namespace App\Services\Integrations\Credentials;

use App\Contracts\Integrations\ReportsCredentialUse;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Container\Attributes\Singleton;

/**
 * What would break if a connected account went away: the workflows, agents and knowledge sources that pin it, as each area reports them.
 *
 * Steps that pin no account fall back to the connector's default one, so
 * the default account also stands in for those.
 */
#[Singleton]
final class CredentialUsage
{
    /** @var array<string, ReportsCredentialUse> */
    private array $reporters = [];

    /** Add a reporter. */
    public function register(ReportsCredentialUse $reporter): void
    {
        $this->reporters[$reporter->key()] = $reporter;
    }

    /**
     * Get what uses the account.
     *
     * @return array<string, mixed>
     */
    public function for(ConnectorCredential $credential): array
    {
        $usage = ['is_default' => (bool) $credential->getAttribute('is_default')];
        $total = 0;

        foreach ($this->reporters as $key => $reporter) {
            $uses = $reporter->uses($credential);
            $usage[$key] = $uses;
            $total += count($uses);
        }

        return [...$usage, 'total' => $total];
    }

    /**
     * Point everything that pins one account at another, area by area.
     *
     * @return array<string, int>
     */
    public function move(ConnectorCredential $from, ConnectorCredential $to): array
    {
        return array_map(fn (ReportsCredentialUse $reporter): int => $reporter->move($from, $to), $this->reporters);
    }
}
