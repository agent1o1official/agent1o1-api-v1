<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Contracts\Runtime\ActsWithEffect;
use App\Data\Runtime\ActionPreview;
use App\Enums\Integrations\ActionEffect;
use App\Models\Runtime\Session;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Knowledge\KnowledgeBase;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Keep a note in the member's own knowledge, so later searches find it. */
final readonly class SaveToKnowledgeTool implements ActsWithEffect, Tool
{
    public const string NAME = 'save_to_knowledge';

    public const string COLLECTION = 'orb';

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Saves a note to the person\'s own knowledge base, private to them, so later searches find it. Use it for reference material they want kept; use remember for short facts about them.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $session = $this->session->loadMissing('workspace');
        $title = $request->string('title')->trim()->toString();
        $chunks = resolve(KnowledgeBase::class)->ingest($session->workspace, $request->string('text')->toString(), $title, self::COLLECTION, ownerId: $session->user_id, replaceSource: true);

        return $chunks->isEmpty() ? 'There was nothing to save.' : "Saved \"{$title}\" to their knowledge.";
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required(),
            'text' => $schema->string()->required(),
        ];
    }

    /**
     * Saving a private note is a small change.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function effect(array $arguments): ActionEffect
    {
        return ActionEffect::Write;
    }

    /**
     * Describe the note.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function preview(array $arguments): ActionPreview
    {
        return new ActionPreview('Save a note: '.Cast::string($arguments['title'] ?? ''), contentPreview: Cast::string($arguments['text'] ?? ''));
    }
}
