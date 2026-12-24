<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Actions\Artifacts\StoreArtifact;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Events\Runtime\FileMade;
use App\Models\Artifacts\Artifact;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Services\Artifacts\DocumentRenderer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Throwable;

/** Make a file for the person: text, a web page, data, or a PDF, Word, Excel or PowerPoint document, kept with the workspace's work; the same name again is a new version. */
final readonly class CreateFileTool implements Tool
{
    public const string NAME = 'create_file';

    private const int MAX_BYTES = 2_000_000;

    /** @var array<string, string> */
    private const array TEXT_TYPES = ['md' => 'text/markdown', 'txt' => 'text/plain', 'csv' => 'text/csv', 'json' => 'application/json', 'html' => 'text/html'];

    public function __construct(private Session $session, private Turn $turn) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Makes a file and saves it to the workspace: md, txt, csv, json or html as written, pdf, docx or pptx from Markdown, or xlsx from rows. Use it when they ask for a file or the result is too long for a reply. Saving the same filename again in this conversation makes a new version. To change a file made in another conversation, pass its id as replaces.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $filename = trim(basename(str_replace('\\', '/', $request->string('filename')->toString())));
        $extension = mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $content = $request->string('content')->toString();
        $type = self::TEXT_TYPES[$extension] ?? DocumentRenderer::FORMATS[$extension] ?? null;

        if ($type === null) {
            return 'End the filename in one of: '.implode(', ', self::extensions()).'.';
        }

        if (trim($content) === '' || strlen($content) > self::MAX_BYTES) {
            return trim($content) === '' ? 'There is nothing to put in the file.' : 'That is too long for one file. Split it up.';
        }

        $replaces = $request->filled('replaces') ? $this->replaced($request->string('replaces')->toString(), $type) : null;

        if ($request->filled('replaces') && ! $replaces instanceof Artifact) {
            return "There is no {$extension} file made for them under that id; leave replaces out to make a new file.";
        }

        try {
            $bytes = isset(DocumentRenderer::FORMATS[$extension]) ? resolve(DocumentRenderer::class)->render($extension, $content) : $content;
        } catch (Throwable $exception) {
            return "The {$extension} couldn't be made from that content: {$exception->getMessage()}";
        }

        $session = $this->session->loadMissing(['workspace', 'user']);
        $filename = Artifact::fitFilename($replaces instanceof Artifact ? $replaces->filename : $filename);
        $previous = $replaces ?? Artifact::withTrashed()->where('workspace_id', $session->workspace_id)->where('filename', $filename)->where('metadata->session_id', $session->id)->latest('version')->first();
        $title = $request->filled('title') ? Str::limit($request->string('title')->toString(), 200, '') : null;
        $artifact = resolve(StoreArtifact::class)->handle($session->workspace, $filename, $type, $bytes, ArtifactOrigin::Made, $session->user, $title, groupId: $previous?->group_id, metadata: ['session_id' => $session->id, 'turn_id' => $this->turn->id, 'made_by' => $session->host], sessionId: $session->id);
        event(new FileMade($session, $artifact));

        return json_encode(['artifact_id' => $artifact->id, 'filename' => $filename, 'version' => $artifact->version], JSON_THROW_ON_ERROR);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'filename' => $schema->string()->required()->description('With its extension, such as report.pdf.'),
            'content' => $schema->string()->required()->description('The text. For pdf and docx: Markdown. For pptx: Markdown with slides separated by a line with ---, each with a # title and a few short bullets. For xlsx: JSON, either a list of rows (objects or lists) or {"sheets": [{"name": "...", "rows": [[...]]}]}.'),
            'title' => $schema->string(),
            'replaces' => $schema->string()->description('The id of a file you made before, to save this as its next version. It keeps that file\'s name.'),
        ];
    }

    /**
     * Get the extensions of the files it makes.
     *
     * @return list<string>
     */
    public static function extensions(): array
    {
        return [...array_keys(self::TEXT_TYPES), ...array_keys(DocumentRenderer::FORMATS)];
    }

    /** Find a file of the same type made here for the person, to put a new version on. */
    private function replaced(string $id, string $type): ?Artifact
    {
        // Nobody signed in, such as a website visitor, has no files of their own to change.
        if ($this->session->user_id === null || ! Str::isUuid($id)) {
            return null;
        }

        return Artifact::query()->where('workspace_id', $this->session->workspace_id)->where('created_by', $this->session->user_id)->where('origin', ArtifactOrigin::Made)->where('metadata->made_by', $this->session->host)->where('mime_type', $type)->find($id);
    }
}
