<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Services\Ai\UntrustedContent;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Search the workspace's knowledge and the member's own notes. */
final readonly class SearchKnowledgeTool implements Tool
{
    public const string NAME = 'search_knowledge';

    private const int RESULTS = 6;

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Searches the workspace\'s knowledge base and the person\'s own saved notes. Use it before answering questions about their work, documents or past decisions.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $session = $this->session->loadMissing(['workspace', 'user']);
        $viewer = $session->user instanceof User ? $session->user : null;
        $hits = resolve(KnowledgeBase::class)->search($session->workspace, $request->string('query')->toString(), topN: self::RESULTS, viewer: $viewer);

        if ($hits->isEmpty()) {
            return 'Nothing in the knowledge base matches. Try other words, or say it isn\'t covered: don\'t guess.';
        }

        $lines = $hits->map(fn (array $hit): string => "[{$hit['source']}] {$hit['text']}")->implode("\n\n");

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
