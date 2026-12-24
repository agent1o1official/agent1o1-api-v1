<?php

declare(strict_types=1);

namespace App\Services\Knowledge\Sources\Readers;

use App\Models\Integrations\ConnectorCredential;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Knowledge\Sources\NodeReader;
use RuntimeException;

/** Read a source through its app's nodes, on the account it was set up with. */
trait ReadsThroughNodes
{
    public function __construct(
        private readonly NodeReader $reader,
    ) {}

    /**
     * Run one of the app's read-only nodes.
     *
     * @param  array<string, mixed>  $config
     *
     * @return array<string, mixed>
     */
    protected function node(KnowledgeSource $source, string $type, array $config = []): array
    {
        return $this->reader->read($type, $source->workspace_id, $source->created_by, $this->credential($source), $config);
    }

    /** Get the account the source reads through. */
    protected function credential(KnowledgeSource $source): ConnectorCredential
    {
        return $source->credential ?? throw new RuntimeException('The connected account for this source was removed. Reconnect it in Apps.');
    }
}
