<?php

declare(strict_types=1);

namespace App\Data\Channels;

/** What came of a message's files: the ones kept, the ones that couldn't be read, and the words of its voice notes. */
final readonly class CollectedFiles
{
    /**
     * @param  array<string, string>  $files  artifact ids with their names
     * @param  list<string>  $skipped
     * @param  list<string>  $transcripts
     */
    public function __construct(
        public array $files = [],
        public array $skipped = [],
        public array $transcripts = [],
    ) {}

    /** Get the message as the model reads it: what was typed and said, and what came of the files. */
    public function text(string $typed, bool $namesFiles): string
    {
        return trim(implode("\n\n", array_filter([
            $typed,
            ...$this->transcripts,
            $namesFiles && $this->files !== [] ? '(Files attached: '.implode(', ', $this->files).')' : '',
            $this->skipped === [] ? '' : '(Files that couldn\'t be read: '.implode(', ', $this->skipped).')',
        ], filled(...))));
    }
}
