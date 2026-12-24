<?php

declare(strict_types=1);

namespace App\Data\Skills;

/** One skill as a repository folder holds it: its SKILL.md and the reference and script files beside it. */
final readonly class SkillPackage
{
    /**
     * @param  list<array{title: string, content: string}>  $references
     * @param  list<array{name: string, description: ?string, language: string, code: string}>  $scripts
     */
    public function __construct(
        public string $path,
        public string $name,
        public ?string $description,
        public string $instructions,
        public array $references,
        public array $scripts,
    ) {}
}
