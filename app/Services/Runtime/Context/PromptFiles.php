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
 * They go with the turn that brought them, and the newest of them with later
 * turns while they fit.
 * Other kinds, and what goes past the size limit, are left out, and the
 * message still names them.
 */
final readonly class PromptFiles
{
    private const int MAX_BYTES = 20 * 1024 * 1024;

    private const int HISTORY_BYTES = 10 * 1024 * 1024;

    private const int HISTORY_FILES = 5;

    private const int IMAGE_TOKENS = 1600;

    private const int MAX_TEXT_CHARS = 120000;

    public function __construct(private OfficeText $office) {}

    /**
     * Get them, in the order they were sent.
     *
     * @return list<Image|Document>
     */
    public function for(Message $message, string $workspaceId): array
    {
        return $this->forIds($message->attachments ?? [], $workspaceId);
    }

    /**
     * Get the workspace files with these ids, in that order.
     *
     * @param  list<string>  $ids
     *
     * @return list<Image|Document>
     */
    public function forIds(array $ids, string $workspaceId): array
    {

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
            $attachment = $this->attachment($file);

            if ($attachment !== null) {
                $files[] = $attachment;
            }
        }

        return $files;
    }

    /**
     * Get the newest files of earlier messages that fit, by the message they came with.
     *
     * @param  list<Message>  $messages  oldest first
     *
     * @return array<string, list<Image|Document>>
     */
    public function forHistory(array $messages, string $workspaceId, int $tokens): array
    {
        $sent = array_filter(array_reverse($messages), fn (Message $message): bool => ($message->attachments ?? []) !== []);

        if ($sent === []) {
            return [];
        }

        $found = Artifact::query()->whereKey(array_unique(array_merge(...array_map(fn (Message $message): array => $message->attachments ?? [], array_values($sent)))))->where('workspace_id', $workspaceId)->get()->keyBy('id');
        $files = [];
        $seen = [];
        $bytes = 0;

        foreach ($sent as $message) {
            foreach ($message->attachments ?? [] as $id) {
                $file = $found->get($id);

                if (! $file instanceof Artifact || isset($seen[$id]) || ! $this->isReadable($file) || count($seen) >= self::HISTORY_FILES) {
                    continue;
                }

                $cost = $this->tokens($file);

                if ($bytes + $file->size > self::HISTORY_BYTES || $cost > $tokens) {
                    continue;
                }

                $attachment = $this->attachment($file);

                if ($attachment !== null) {
                    $files[$message->id][] = $attachment;
                    $seen[$id] = true;
                    $bytes += $file->size;
                    $tokens -= $cost;
                }
            }
        }

        return $files;
    }

    /** Get a file as the model reads it, or null when there is nothing to read in it. */
    private function attachment(Artifact $file): Image|Document|null
    {
        if (! OfficeText::reads($file->mime_type)) {
            return $file->toPromptAttachment();
        }

        $text = $this->office->of($file);

        return $text === null ? null : Document::fromString($text, 'text/plain')->as("{$file->filename}.txt");
    }

    /** Estimate what a file costs the window, on the high side. */
    private function tokens(Artifact $file): int
    {
        $perToken = max(1, config()->integer('runtime.context.chars_per_token'));

        return match (true) {
            in_array($file->mime_type, Artifact::IMAGE_MIME_TYPES, true) => self::IMAGE_TOKENS,
            $file->mime_type === 'application/pdf' => max(2 * self::IMAGE_TOKENS, intdiv($file->size, 20)),
            OfficeText::reads($file->mime_type) => intdiv(min($file->size * 5, self::MAX_TEXT_CHARS), $perToken),
            default => intdiv($file->size, $perToken),
        };
    }

    /** Determine whether a model can read the file's kind. */
    private function isReadable(Artifact $file): bool
    {
        return OfficeText::reads($file->mime_type) || in_array($file->mime_type, [...Artifact::IMAGE_MIME_TYPES, ...Artifact::TEXT_MIME_TYPES, 'application/pdf'], true);
    }
}
