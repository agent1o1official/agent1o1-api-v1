<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources;

use App\Contracts\Integrations\DeclaresEffect;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Registry\NodeRegistry;
use LogicException;

/** Run a read-only app node on one connected account, to read from an app outside a workflow. */
final readonly class NodeReader
{
    public function __construct(
        private NodeRegistry $nodes,
    ) {}

    /**
     * Run the node and get its output.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     */
    public function read(string $type, string $workspaceId, ?string $userId, ConnectorCredential $credential, array $config = []): array
    {
        $node = $this->nodes->resolve($type);

        if (! $node instanceof DeclaresEffect || $node->effect($config) !== ActionEffect::Read) {
            throw new LogicException("[{$type}] is not a read-only node, so it can't be used to read knowledge.");
        }

        return $node->execute(new NodeContext($workspaceId, $userId), [...$config, 'credential_id' => $credential->id]);
    }
}
