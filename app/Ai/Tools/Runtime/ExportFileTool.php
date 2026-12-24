<?php

declare(strict_types=1);

namespace App\Ai\Tools\Runtime;

use App\Actions\Artifacts\StoreArtifact;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Events\Runtime\FileMade;
use App\Models\Artifacts\Artifact;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Sandbox\Sandboxes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Symfony\Component\Mime\MimeTypes;

/** Hand the person a file that code made on the session's computer, kept with the workspace's work. */
final readonly class ExportFileTool implements Tool
{
    public const string NAME = 'export_file';

    private const int MAX_BYTES = 25_000_000;

    private const string HOME = '/home/user/';

    /**
     * Create a new tool instance.
     */
    public function __construct(private Turn $turn) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Gives the person a file your code saved on your computer, such as a chart, spreadsheet or converted document, and keeps it with the workspace\'s work. Save it under /home/user with run_code first. Exporting the same name again in this conversation makes a new version.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $path = $this->path($request->string('path')->toString());

        if ($path === null) {
            return 'Give the path of a file under /home/user.';
        }

        $bytes = resolve(Sandboxes::class)->readFile($this->turn->session, $path);

        if ($bytes === null) {
            return "There is no file at {$path}. Your computer may have stopped; make the file again with run_code.";
        }

        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return $bytes === '' ? 'That file is empty.' : 'That file is too big to hand over (the limit is 25 MB).';
        }

        $session = $this->turn->session->loadMissing(['workspace', 'user']);
        $filename = $request->filled('filename') ? basename(str_replace('\\', '/', $request->string('filename')->toString())) : basename($path);
        $type = MimeTypes::getDefault()->getMimeTypes(mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION)))[0] ?? 'application/octet-stream';
        $filename = Artifact::fitFilename($filename);
        $previous = Artifact::withTrashed()->where('workspace_id', $session->workspace_id)->where('filename', $filename)->where('metadata->session_id', $session->id)->latest('version')->first();
        $title = $request->filled('title') ? Str::limit($request->string('title')->toString(), 200, '') : null;
        $artifact = resolve(StoreArtifact::class)->handle($session->workspace, $filename, $type, $bytes, ArtifactOrigin::Made, $session->user, $title, groupId: $previous?->group_id, metadata: ['session_id' => $session->id, 'turn_id' => $this->turn->id, 'made_by' => $session->host, 'from' => $path], sessionId: $session->id);
        event(new FileMade($session, $artifact));

        return json_encode(['artifact_id' => $artifact->id, 'filename' => $filename, 'version' => $artifact->version, 'bytes' => strlen($bytes)], JSON_THROW_ON_ERROR);
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->required()->description('Where the file is, such as /home/user/chart.png.'),
            'filename' => $schema->string()->description('The name to give it; defaults to the file\'s own.'),
            'title' => $schema->string(),
        ];
    }

    /** Get the full path inside the home folder, or null for one that leaves it. */
    private function path(string $path): ?string
    {
        $path = trim($path);
        $full = str_starts_with($path, '/') ? $path : self::HOME.$path;

        return str_starts_with($full, self::HOME) && ! str_contains($full, '..') && strlen($full) > strlen(self::HOME) ? $full : null;
    }
}
