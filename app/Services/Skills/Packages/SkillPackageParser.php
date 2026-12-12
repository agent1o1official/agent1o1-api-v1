<?php

declare(strict_types=1);

namespace App\Services\Skills\Packages;

use App\Data\Skills\SkillPackage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Read the skills in a repository's files: each folder with a SKILL.md, its frontmatter name and description,
 * and the reference and script files beside it.
 *
 * Strict mode, for two-way sync, refuses anything it would otherwise skip,
 * so nothing is lost when it is written back.
 */
final class SkillPackageParser
{
    public const int MAX_SKILLS = 100;

    public const int MAX_FILES_PER_SKILL = 30;

    public const array REFERENCE_EXTENSIONS = ['md', 'markdown', 'txt', 'json', 'yaml', 'yml', 'csv'];

    public const array SCRIPT_LANGUAGES = ['py' => 'python', 'js' => 'javascript', 'mjs' => 'javascript', 'cjs' => 'javascript', 'ts' => 'typescript', 'sh' => 'bash', 'bash' => 'bash'];

    /**
     * Find the skills under a folder.
     *
     * @param  array<string, string>  $files  path to contents
     *
     * @return list<SkillPackage>
     */
    public function parse(array $files, ?string $root = null, bool $strict = false): array
    {
        $root = trim((string) $root, '/');
        $skillFiles = array_filter(array_keys($files), fn (string $path): bool => basename($path) === 'SKILL.md' && $this->within($path, $root));

        if ($strict && count($skillFiles) > self::MAX_SKILLS) {
            throw new RuntimeException('The repository folder contains more than 100 skills.');
        }

        $folders = array_map($this->folder(...), $skillFiles);
        sort($folders);
        $folders = array_slice($folders, 0, self::MAX_SKILLS);

        return array_values(array_filter(array_map(fn (string $folder): ?SkillPackage => $this->package($folder, $files, $folders, $strict), $folders)));
    }

    /**
     * Read one skill folder; null when it has no instructions.
     *
     * @param  array<string, string>  $files
     * @param  list<string>  $folders
     */
    private function package(string $folder, array $files, array $folders, bool $strict): ?SkillPackage
    {
        [$meta, $body] = $this->frontmatter($files[ltrim("{$folder}/SKILL.md", '/')] ?? '');
        $description = trim($meta['description'] ?? '') ?: null;
        $instructions = trim($body) ?: (string) $description;

        if ($strict && ($instructions === '' || ! mb_check_encoding($instructions, 'UTF-8'))) {
            throw new RuntimeException('Every synced SKILL.md must contain UTF-8 instructions.');
        }

        if ($instructions === '') {
            return null;
        }

        $nested = array_filter($folders, fn (string $other): bool => $other !== $folder && $this->within($other.'/', $folder));
        $references = [];
        $scripts = [];

        foreach ($files as $path => $content) {
            if (! $this->within($path, $folder) || basename($path) === 'SKILL.md' || array_filter($nested, fn (string $other): bool => $this->within($path, $other)) !== []) {
                continue;
            }

            $relative = ltrim(Str::after($path, $folder === '' ? '' : "{$folder}/"), '/');
            $extension = Str::lower(pathinfo($path, PATHINFO_EXTENSION));
            $isScript = isset(self::SCRIPT_LANGUAGES[$extension]);
            $isReference = in_array($extension, self::REFERENCE_EXTENSIONS, true);

            if ($strict && mb_strlen($relative) > 255) {
                throw new RuntimeException('A synced skill file path exceeds 255 characters.');
            }

            if ($strict && (($isScript && count($scripts) >= self::MAX_FILES_PER_SKILL) || ($isReference && count($references) >= self::MAX_FILES_PER_SKILL))) {
                throw new RuntimeException('A synced skill supports at most 30 references and 30 scripts.');
            }

            if (! mb_check_encoding($content, 'UTF-8') || trim($content) === '') {
                continue;
            }

            if ($isScript && count($scripts) < self::MAX_FILES_PER_SKILL) {
                $scripts[] = ['name' => Str::limit($relative, 255, ''), 'description' => null, 'language' => self::SCRIPT_LANGUAGES[$extension], 'code' => $content];
            } elseif ($isReference && count($references) < self::MAX_FILES_PER_SKILL) {
                $references[] = ['title' => Str::limit($relative, 255, ''), 'content' => $content];
            }
        }

        $name = trim($meta['name'] ?? '') ?: ($folder === '' ? 'Skill' : basename($folder));

        if ($strict && mb_strlen($name) > 255) {
            throw new RuntimeException('A synced skill name exceeds 255 characters.');
        }

        return new SkillPackage($folder, Str::limit($name, 255, ''), $description, $instructions, $references, $scripts);
    }

    /**
     * Split a SKILL.md into its frontmatter fields and its body; folded and literal blocks are read too.
     *
     * @return array{array<string, string>, string}
     */
    private function frontmatter(string $markdown): array
    {
        $markdown = str_replace("\r\n", "\n", ltrim($markdown, "\u{FEFF}"));

        if (preg_match('/\A---\n(.*?)\n---[ \t]*(?:\n|\z)(.*)\z/s', $markdown, $match) !== 1) {
            return [[], $markdown];
        }

        $meta = [];
        $key = null;
        $block = null;
        $lines = [];

        foreach (explode("\n", $match[1]) as $line) {
            if ($key !== null && ($line === '' || preg_match('/^\s/', $line) === 1)) {
                $lines[] = $block === '|' ? (string) preg_replace('/^ {1,2}/', '', $line) : $line;

                continue;
            }

            $meta = $this->withBlock($meta, $key, $block, $lines);
            $key = null;
            $block = null;
            $lines = [];

            if (preg_match('/^([A-Za-z0-9_-]+):\s*(.*)$/', $line, $field) !== 1) {
                continue;
            }

            $value = trim($field[2]);

            if ($value === '' || preg_match('/^[|>][+-]?$/', $value) === 1) {
                $key = $field[1];
                $block = $value === '' ? '>' : $value[0];

                continue;
            }

            $meta[$field[1]] = $this->scalar($value);
        }

        $meta = $this->withBlock($meta, $key, $block, $lines);

        return [$meta, $match[2]];
    }

    /**
     * Add a finished multi-line field: a literal block keeps its lines, a folded one joins them.
     *
     * @param  array<string, string>  $meta
     * @param  list<string>  $lines
     *
     * @return array<string, string>
     */
    private function withBlock(array $meta, ?string $key, ?string $block, array $lines): array
    {
        if ($key !== null && $lines !== []) {
            $meta[$key] = trim($block === '|' ? implode("\n", $lines) : implode(' ', array_map(trim(...), $lines)));
        }

        return $meta;
    }

    /** Read a YAML scalar: quoted either way, or plain with any trailing comment removed. */
    private function scalar(string $value): string
    {
        if (preg_match('/^"(.*)"$/s', $value, $quoted) === 1) {
            return stripcslashes($quoted[1]);
        }

        if (preg_match("/^'(.*)'$/s", $value, $quoted) === 1) {
            return str_replace("''", "'", $quoted[1]);
        }

        return trim((string) preg_replace('/\s+#.*$/', '', $value));
    }

    /** Get the folder of a SKILL.md; the repository root is the empty string. */
    private function folder(string $skillFile): string
    {
        $folder = dirname($skillFile);

        return $folder === '.' ? '' : $folder;
    }

    /** Determine whether a path is inside a folder. */
    private function within(string $path, string $folder): bool
    {
        return $folder === '' || str_starts_with($path, "{$folder}/");
    }
}
