<?php

declare(strict_types=1);

namespace App\Services\Integrations\Credentials;

use App\Contracts\Integrations\ChecksAccount;
use App\Data\Integrations\AccountCheck;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Registry\NodeDiscovery;
use Illuminate\Http\Client\ConnectionException;

/**
 * Check a connected account with its app's own check.
 *
 * An app with no check of its own passes when its token can be read or renewed.
 */
final readonly class AccountChecker
{
    public function __construct(
        private NodeDiscovery $discovery,
        private CredentialTokens $tokens,
    ) {}

    /** Run the app's check with the account's token or key. */
    public function check(ConnectorCredential $credential): AccountCheck
    {
        $appName = $credential->connector->name;

        try {
            $token = $credential->connector->isOAuth() ? $this->tokens->accessToken($credential, markUsed: false) : $this->key($credential);
        } catch (ConnectorFailed $exception) {
            return new AccountCheck(false, $exception->getMessage(), rejected: true);
        }

        $class = $this->discovery->accountChecks()[$credential->connector->key] ?? null;
        $check = $class === null ? null : resolve($class);

        if (! $check instanceof ChecksAccount) {
            return new AccountCheck(true, "{$appName} has a valid access token.");
        }

        try {
            return $check->check($credential, $token);
        } catch (ConnectionException) {
            return new AccountCheck(false, "Couldn't reach {$appName}. Try again in a moment.");
        }
    }

    /**
     * Get the key typed in for the account.
     *
     * @throws ConnectorFailed when there is none
     */
    private function key(ConnectorCredential $credential): string
    {
        $key = $credential->data['api_key'] ?? $credential->data['access_token'] ?? null;

        return is_string($key) && trim($key) !== '' ? trim($key) : throw new ConnectorFailed("{$credential->connector->name} needs an API key.");
    }
}
