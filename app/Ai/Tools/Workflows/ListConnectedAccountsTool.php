<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Models\Integrations\ConnectorCredential;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Override;

/** List the accounts the member can use in the workspace. */
final class ListConnectedAccountsTool extends BuilderTool
{
    /** Get the tool's name. */
    #[Override]
    public function name(): string
    {
        return 'list_connected_accounts';
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return "List the accounts connected in this workspace (id, name, connector, whether it is the default and whether it has expired). A node for an app takes one as its config \"credential_id\"; match the account's connector to the node's category from list_available_nodes.";
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $accounts = ConnectorCredential::query()
            ->with('connector')
            ->where('workspace_id', $this->session->workspace_id)
            ->visibleTo($this->editor())
            ->orderBy('name')
            ->get();

        if ($accounts->isEmpty()) {
            return 'No accounts are connected in this workspace yet. Leave credential_id empty and tell the user which app to connect.';
        }

        return $this->json($accounts->map(fn (ConnectorCredential $credential): array => [
            'id' => $credential->id,
            'name' => $credential->name,
            'connector' => $credential->connector->key,
            'connector_name' => $credential->connector->name,
            'scope' => $credential->scope->value,
            'is_default' => $credential->is_default,
            'expired' => $credential->isExpired(),
        ])->all());
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
