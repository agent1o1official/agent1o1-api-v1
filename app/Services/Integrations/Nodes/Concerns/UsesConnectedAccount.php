<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes\Concerns;

use App\Data\Integrations\NodeContext;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Credentials\CredentialResolver;
use App\Services\Integrations\Credentials\CredentialTokens;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

/**
 * Give an app's node the account it runs with: the one its settings name, or the default.
 *
 * The app is the node's category.
 */
trait UsesConnectedAccount
{
    /**
     * Get the account's access token, renewed first if it is about to run out.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws ConnectorFailed
     */
    protected function accessToken(NodeContext $context, array $config): string
    {
        return resolve(CredentialTokens::class)->accessToken($this->connectedCredential($context, $config));
    }

    /**
     * Get everything stored for the account, such as a key and a subdomain.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     *
     * @throws ConnectorFailed
     */
    protected function accountData(NodeContext $context, array $config): array
    {
        $credential = $this->connectedCredential($context, $config);
        $credential->forceFill(['last_used_at' => now()])->saveQuietly();

        return $credential->data;
    }

    /**
     * Get the account picker setting.
     *
     * @return array{credential_id: array<string, mixed>}
     */
    protected function credentialFields(): array
    {
        return ['credential_id' => Field::credential($this->connectorKey())];
    }

    /** Get the key of the app the node belongs to. */
    protected function connectorKey(): string
    {
        return AsNode::of(static::class)->category ?? '';
    }

    /**
     * Find the account to run with.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws ConnectorFailed
     */
    private function connectedCredential(NodeContext $context, array $config): ConnectorCredential
    {
        $credentialId = $config['credential_id'] ?? null;

        return resolve(CredentialResolver::class)->resolve($this->connectorKey(), $context->workspaceId, $context->userId, is_string($credentialId) ? $credentialId : null);
    }
}
