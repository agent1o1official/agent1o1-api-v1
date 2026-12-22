<?php

declare(strict_types=1);

namespace App\Services\Skills\Packages;

use App\Data\Skills\SkillPackage;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillReference;
use App\Models\Skills\SkillScript;
use RuntimeException;

/** Write a skill as the files of its repository folder, the same way the parser reads them back. */
final class SkillPackageWriter
{
    public const int MAX_FILE_BYTES = 256 * 1024;

    /** Turn a stored skill into its package. */
    public function fromSkill(Skill $skill): SkillPackage
    {
        return new SkillPackage(
            (string) $skill->source_path,
            $skill->source_name ?? $skill->name,
            $skill->description,
            $skill->instructions,
            array_values($skill->references->map(fn (SkillReference $reference): array => ['title' => $reference->title, 'content' => $reference->content])->all()),
            array_values($skill->scripts->map(fn (SkillScript $script): array => ['name' => $script->name, 'description' => $script->description, 'language' => $script->language, 'code' => $script->code])->all()),
        );
    }

    /**
     * Get the folder's files, relative to it, sorted by path.
     *
     * @return array<string, string>
     */
    public function files(SkillPackage $package): array
    {
        if (count($package->references) > SkillPackageParser::MAX_FILES_PER_SKILL || count($package->scripts) > SkillPackageParser::MAX_FILES_PER_SKILL) {
            throw new RuntimeException('A synced skill supports at most 30 references and 30 scripts.');
        }

        $files = ['SKILL.md' => "---\nname: ".$this->scalar($package->name)."\ndescription: ".$this->scalar($package->description ?? '')."\n---\n".trim($package->instructions)."\n"];

        foreach ($package->references as $reference) {
            $path = $reference['title'];

            if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), SkillPackageParser::REFERENCE_EXTENSIONS, true)) {
                $path .= '.md';
            }

            $this->add($files, $path, $reference['content']);
        }

        foreach ($package->scripts as $script) {
            $extensions = array_keys(SkillPackageParser::SCRIPT_LANGUAGES, $script['language'], true);

            if ($extensions === []) {
                throw new RuntimeException('This script language cannot be synced to a skill repository.');
            }

            $path = $script['name'];

            if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $extensions, true)) {
                $path .= '.'.$extensions[0];
            }

            $this->add($files, $path, $script['code']);
        }

        foreach ($files as $content) {
            if (strlen($content) > self::MAX_FILE_BYTES || ! mb_check_encoding($content, 'UTF-8') || trim($content) === '') {
                throw new RuntimeException('Synced files must contain UTF-8 text and be at most 256 KB.');
            }
        }

        ksort($files);

        return $files;
    }

    /** Refuse an absolute path, dot segments, backslashes or control characters. */
    public function validatePath(string $path): void
    {
        if ($path === '' || strlen($path) > 255 || preg_match('#(^/|\\\\|[\x00-\x1f\x7f]|(^|/)\.{1,2}(/|$)|//|/$)#', $path) === 1) {
            throw new RuntimeException('Use a relative repository path without dot segments or backslashes.');
        }
    }

    /** Keep a SKILL.md's other frontmatter fields when writing its name and description back. */
    public function markdown(string $canonical, ?string $original): string
    {
        if ($original === null || preg_match('/\A---\n(.*?)\n---[^\n]*(?:\n|\z)/s', str_replace("\r\n", "\n", ltrim($original, "\u{FEFF}")), $match) !== 1) {
            return $canonical;
        }

        $metadata = (string) preg_replace('/^(?:name|description):[^\n]*(?:\n(?:[ \t]+[^\n]*|(?=\n)))*/m', '', $match[1]);

        return trim($metadata) === '' ? $canonical : (string) preg_replace_callback('/\n---\n/', fn (): string => "\n".trim($metadata)."\n---\n", $canonical, 1);
    }

    /**
     * Add a file to the folder.
     *
     * @param  array<string, string>  $files
     */
    private function add(array &$files, string $path, string $content): void
    {
        $this->validatePath($path);

        if (basename($path) === 'SKILL.md' || isset($files[$path])) {
            throw new RuntimeException('Skill files must have unique paths and cannot replace SKILL.md.');
        }

        $files[$path] = $content;
    }

    /** Write a frontmatter value as a quoted string. */
    private function scalar(string $value): string
    {
        return json_encode(trim($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
