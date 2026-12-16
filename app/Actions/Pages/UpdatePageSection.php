<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Exceptions\Pages\PageChangeRefused;
use App\Models\Pages\PageSection;
use App\Services\Pages\PageSchema;

/** Rename a saved section, or replace its block. */
final readonly class UpdatePageSection
{
    /** Create a new action instance. */
    public function __construct(private PageSchema $schema) {}

    /**
     * Change it.
     *
     * @param  ?array<string, mixed>  $block
     *
     * @throws PageChangeRefused
     */
    public function handle(PageSection $section, ?string $name = null, ?array $block = null): PageSection
    {
        if ($name !== null) {
            $section->name = $name;
        }

        if ($block !== null) {
            $section->block = $this->schema->section($block);
        }

        $section->save();

        return $section;
    }
}
