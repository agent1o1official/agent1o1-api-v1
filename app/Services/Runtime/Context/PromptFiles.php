<?php

declare(strict_types=1);

namespace App\Services\Runtime\Context;

use App\Models\Artifacts\Artifact;
use App\Models\Runtime\Message;
use App\Services\Artifacts\OfficeText;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;

/**
 * The files sent with a message, as the model can read them: images, PDFs and text, with Word, PowerPoint and Excel files as their text.
 *
 * They go with the turn that brought them; later turns only have the text.
 * Other kinds, and what goes past the size limit, are left out, and the
 * message still names them.
 */
final readonly class PromptFiles
{
    private const int MAX_BYTES = 20 * 1024 * 1024;

    public function __construct(private OfficeText $office) {}

    /**
     * Get them, in the order they were sent.
     *
     * @return list<Image|Document>
     */
    public function for(Message $message, string $workspaceId): array
    {
        $ids = $message->attachments ?? [];

        if ($ids === []) {
            return [];
        }

        $found = Artifact::query()->whereKey($ids)->where('workspace_id', $workspaceId)->get()->keyBy('id');
        $files = [];
        $bytes = 0;

        foreach ($ids as $id) {
            $file = $found->get($id);

            if (! $file instanceof Artifact || ! $this->isReadable($file) || $bytes + $file->size > self::MAX_BYTES) {
                continue;
            }

            $bytes += $file->size;
            $text = OfficeText::reads($file->mime_type) ? $this->office->of($file) : null;
            $attachment = OfficeText::reads($file->mime_type) ? ($text === null ? null : Document::fromString($text, 'text/plain')->as("{$file->filename}.txt")) : $file->toPromptAttachment();

            if ($attachment !== null) {
                $files[] = $attachment;
            }
        }

        return $files;
    }

    /** Determine whether a model can read the file's kind. */
    private function isReadable(Artifact $file): bool
    {
        return OfficeText::reads($file->mime_type) || in_array($file->mime_type, [...Artifact::IMAGE_MIME_TYPES, ...Artifact::TEXT_MIME_TYPES, 'application/pdf'], true);
    }
}
