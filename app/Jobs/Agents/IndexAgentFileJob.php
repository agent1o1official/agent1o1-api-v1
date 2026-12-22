<?php

declare(strict_types=1);

namespace App\Jobs\Agents;

use App\Models\Agents\AgentConversation;
use App\Models\Artifacts\Artifact;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Runtime\Session;
use App\Services\Agents\AgentHost;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Storage;

/** Make a text file an agent made searchable by that agent later, keeping only its newest version. */
#[Timeout(85)]
#[Tries(3)]
final class IndexAgentFileJob implements ShouldQueue
{
    use Queueable;

    /** The file types whose text is worth searching. */
    public const array TEXT_TYPES = ['text/plain', 'text/markdown', 'text/html', 'text/csv', 'application/json', 'application/xml', 'text/xml', 'text/yaml', 'application/yaml'];

    /**
     * Create a new job instance.
     */
    public function __construct(public string $artifactId) {}

    /**
     * Get the seconds to wait before each retry.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    /** Execute the job. */
    public function handle(KnowledgeBase $knowledgeBase): void
    {
        $artifact = Artifact::query()->with('workspace')->find($this->artifactId);
        $sessionId = $artifact?->metadata['session_id'] ?? null;
        $session = is_string($sessionId) ? Session::query()->find($sessionId) : null;
        $agentId = $session?->host === AgentHost::KEY ? AgentConversation::query()->whereKey($session->host_id)->value('agent_id') : null;

        // A retry can run after a newer version was made, and must not put the old text back.
        if ($artifact === null || ! is_string($agentId) || $artifact->versions()->where('version', '>', $artifact->version)->exists()) {
            return;
        }

        $text = (string) Storage::disk($artifact->disk)->get($artifact->path);

        if (trim($text) !== '') {
            $knowledgeBase->ingest($artifact->workspace, $text, $artifact->filename, DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.$agentId, ['artifact_id' => $artifact->id, 'group_id' => $artifact->group_id], replaceSource: true);
        }
    }
}
