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

/** Read a whole knowledge document found by a search. */
final readonly class ReadKnowledgeTool implements Tool
{
    public const string NAME = 'read_knowledge';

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
        return 'Reads a whole knowledge document by the source name search_knowledge gave, when a snippet is not enough.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $session = $this->session->loadMissing(['workspace', 'user']);
        $reader = new FileReader($session->id, $this->sharedChat ? null : $session->user);
        $source = $request->string('source')->toString();
        $text = resolve(KnowledgeBase::class)->readDocument($session->workspace, $source, $this->collections, $this->collections === null && $session->user instanceof User ? $session->user : null, reader: $reader);

        return $text === null ? "There is no document called \"{$source}\"." : UntrustedContent::wrap("knowledge:{$source}", $this->cites ? KnowledgeCitations::entry('D', $source, $source, null, $text) : $text);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['source' => $schema->string()->required()];
    }
}
