<?php

declare(strict_types=1);

namespace App\Contracts\Integrations;

use App\Data\Integrations\AccountCheck;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Http\Client\ConnectionException;

/** Check that an app's connected account still works, and find out who it signs in as. */
interface ChecksAccount
{
    /**
     * Get the keys of the apps it checks.
     *
     * @return list<string>
     */
    public function connectors(): array;

    /**
     * Check the account with its access token or key.
     *
     * @throws ConnectionException when the app can't be reached
     */
    public function check(ConnectorCredential $credential, string $token): AccountCheck;
}
