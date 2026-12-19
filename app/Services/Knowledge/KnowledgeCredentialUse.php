<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Contracts\Integrations\ReportsCredentialUse;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Integrations\Nodes\Cast;

/** Report the knowledge sources that sync through a connected account. */
final readonly class KnowledgeCredentialUse implements ReportsCredentialUse
{
    /** Get the key its list is shown under. */
    public function key(): string
    {
        return 'knowledge_sources';
    }

    /**
     * List the sources.
     *
     * @return list<array{id: string, name: string, count: int}>
     */
    public function uses(ConnectorCredential $credential): array
    {
        return array_values(KnowledgeSource::query()->where('workspace_id', $credential->workspace_id)->where('connector_credential_id', $credential->id)->orderBy('name')->get(['id', 'name'])
            ->map(fn (KnowledgeSource $source): array => ['id' => $source->id, 'name' => Cast::string($source->getAttribute('name')), 'count' => 1])->all());
    }

    /** Sync the sources through another account. */
    public function move(ConnectorCredential $from, ConnectorCredential $to): int
    {
        return KnowledgeSource::query()->where('workspace_id', $from->workspace_id)->where('connector_credential_id', $from->id)->update(['connector_credential_id' => $to->id]);
    }
}
