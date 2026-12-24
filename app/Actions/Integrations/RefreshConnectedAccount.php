<?php

declare(strict_types=1);

namespace App\Actions\Integrations;

use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Credentials\CredentialTokens;

/** Renew a connected account's tokens ahead of time, so the next step that uses it doesn't wait on the provider. */
final readonly class RefreshConnectedAccount
{
    /**
     * Create a new action instance.
     */
    public function __construct(private CredentialTokens $tokens) {}

    /** Renew them; an account the provider refused is already flagged to be reconnected. */
    public function handle(ConnectorCredential $credential): void
    {
        try {
            $this->tokens->refresh($credential, force: true);
        } catch (ConnectorFailed) {
            return;
        }
    }
}
