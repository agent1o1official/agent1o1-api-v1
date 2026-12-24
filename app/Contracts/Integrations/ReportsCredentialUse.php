<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

use App\Models\Integrations\ConnectorCredential;

/** Something that can name what uses a connected account, so people see what breaks if it goes away, and move it to another. */
interface ReportsCredentialUse
{
    /** Get the key its list is shown under, such as workflows. */
    public function key(): string;

    /**
     * List what uses the account by pinning it.
     *
     * @return list<array{id: string, name: string, count: int}>
     */
    public function uses(ConnectorCredential $credential): array;

    /** Point everything that pins one account at another, and get how many things moved. */
    public function move(ConnectorCredential $from, ConnectorCredential $to): int;
}
