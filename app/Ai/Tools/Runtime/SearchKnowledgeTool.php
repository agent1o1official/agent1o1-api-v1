<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Data\Knowledge\FileReader;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Services\Ai\UntrustedContent;
use App\Services\Knowledge\KnowledgeBase;
use App\Services\Runtime\Context\KnowledgeCitations;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Search the knowledge a session may read: for a member, the workspace's and their own notes; for an agent, only its collections. */
final readonly class SearchKnowledgeTool implements Tool
{
    public const string NAME = 'search_knowledge';

    private const int RESULTS = 6;

    /**
     * @param  ?list<string>  $collections  null for every collection the member can see
     * @param  bool  $cites  whether replies name their sources
     * @param  bool  $sharedChat  whether others read the replies, so only files made here may be used
     */
    public function __construct(
        private Session $session,
        private ?array $collections = null,
        private bool $cites = false,
        private bool $sharedChat = false,
    ) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Searches the knowledge base you have access to. Use it before answering questions it may cover, and don\'t guess when it has nothing.'.($this->cites ? ' After each sentence you take from it, put the ref of the result that supports it, such as [K1A2B3C].' : '');
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $session = $this->session->loadMissing(['workspace', 'user']);
        $reader = new FileReader($session->id, $this->sharedChat ? null : $session->user);
        $viewer = $this->collections === null && $session->user instanceof User ? $session->user : null;
        $hits = resolve(KnowledgeBase::class)->search($session->workspace, $request->string('query')->toString(), $this->collections, self::RESULTS, $viewer, reader: $reader);

        if ($hits->isEmpty()) {
            return 'Nothing in the knowledge base matches. Try other words, or say it isn\'t covered: don\'t guess.';
        }

        $lines = $hits->map(fn (array $hit): string => $this->cites ? KnowledgeCitations::entry('K', $hit['id'], $hit['source'], is_string($hit['url']) ? $hit['url'] : null, $hit['text']) : "[{$hit['source']}] {$hit['text']}")->implode("\n\n");

        return UntrustedContent::wrap('knowledge', $lines);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['query' => $schema->string()->required()];
    }
}
