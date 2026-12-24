<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Actions\Artifacts\StoreArtifact;
use App\Enums\Artifacts\ArtifactKind;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Enums\Orb\MessageKind;
use App\Enums\Orb\MessageRole;
use App\Models\Artifacts\Artifact;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Delivery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Save a finished piece of work to the member's Orbit: a brief, document, deck, sheet, dashboard or site, linked to the task it was made for and the sources it used.
 *
 * Saving again with `replaces` makes a new version of the same piece instead of a copy.
 */
final readonly class SaveWorkTool implements Tool
{
    public const string NAME = 'save_work';

    /** @var array<string, array{0: string, 1: string}> the type and extension each kind is saved as */
    private const array FORMATS = [
        'brief' => ['text/markdown', 'md'],
        'document' => ['text/markdown', 'md'],
        'deck' => ['text/markdown', 'md'],
        'sheet' => ['text/csv', 'csv'],
        'dashboard' => ['text/html', 'html'],
        'site' => ['text/html', 'html'],
    ];

    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Saves a finished piece of work to the person\'s Orbit, where they find it again: a brief or document (markdown), a deck (markdown, slides separated by a line with ---), a sheet (CSV), or a dashboard or site (one self-contained HTML page). Use it for anything bigger than a chat reply. When they want a PowerPoint, Word, Excel or PDF file to use elsewhere, make it with create_file as well. Name the sources you used. To improve something you saved before, pass its id as replaces; that makes a new version.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $session = $this->session->loadMissing(['workspace', 'user']);
        $kind = ArtifactKind::tryFrom($request->string('kind')->toString());
        $format = $kind === null ? null : (self::FORMATS[$kind->value] ?? null);

        if ($kind === null || $format === null) {
            return 'Pick a kind: '.implode(', ', array_keys(self::FORMATS)).'.';
        }

        $title = Str::limit($request->string('title')->trim()->toString() ?: 'Untitled', 200, '');
        $previous = $request->filled('replaces') ? $this->previous($request->string('replaces')->toString()) : null;

        if ($request->filled('replaces') && ! $previous instanceof Artifact) {
            return 'There is nothing of theirs saved under that id; leave replaces out to save a new piece.';
        }

        $thread = Thread::query()->find($session->host_id);
        $task = $thread instanceof Thread ? Task::query()->where('thread_id', $thread->id)->first() : null;
        $sources = array_values(array_filter(array_map(fn (array $source): array => array_filter(['title' => Cast::string($source['title'] ?? ''), 'url' => Cast::string($source['url'] ?? '')], filled(...)), Cast::rows($request->array('sources'))), fn (array $source): bool => $source !== []));

        $artifact = resolve(StoreArtifact::class)->handle(
            $session->workspace,
            (Str::slug($title) ?: 'untitled').'.'.$format[1],
            $format[0],
            $request->string('content')->toString(),
            ArtifactOrigin::Made,
            $session->user,
            $title,
            $kind,
            $previous?->group_id,
            $task ?? $previous?->subject,
            $sources,
            ['made_by' => 'orb', 'thread_id' => $thread?->id],
        );

        if ($thread instanceof Thread) {
            $message = $thread->messages()->create([
                'role' => MessageRole::Orb,
                'kind' => MessageKind::Result,
                'content' => ($artifact->version > 1 ? "Updated \"{$title}\" (version {$artifact->version})" : "Saved \"{$title}\"").' to your Orbit.',
                'card' => ['artifact_id' => $artifact->id, 'group_id' => $artifact->group_id, 'title' => $title, 'kind' => $kind->value, 'version' => $artifact->version, 'task_id' => $task?->id],
                'source' => 'orb',
            ]);
            $thread->forceFill(['last_message_at' => now()])->save();
            resolve(Delivery::class)->send($message);
        }

        return "Saved \"{$title}\" to their Orbit as version {$artifact->version}; its id is {$artifact->id}. Tell them it's there.";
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
            'kind' => $schema->string()->enum(array_keys(self::FORMATS))->required(),
            'content' => $schema->string()->required(),
            'sources' => $schema->array()->items($schema->object(['title' => $schema->string(), 'url' => $schema->string()])),
            'replaces' => $schema->string()->description('The id of a piece you saved before, to save this as its next version.'),
        ];
    }

    /** Find a piece Orb saved for the member, to put a new version on. */
    private function previous(string $id): ?Artifact
    {
        return Str::isUuid($id) ? Artifact::query()->where('workspace_id', $this->session->workspace_id)->where('created_by', $this->session->user_id)->where('origin', ArtifactOrigin::Made)->with('subject')->find($id) : null;
    }
}
