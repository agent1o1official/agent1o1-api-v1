<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Exceptions\Pages\PageChangeRefused;
use App\Models\Auth\User;
use App\Models\Pages\PageSection;
use App\Models\Workspaces\Workspace;
use App\Services\Pages\PageSchema;

/** Save a block as a section the workspace's pages can reuse. */
final readonly class SavePageSection
{
    /** Create a new action instance. */
    public function __construct(private PageSchema $schema) {}

    /**
     * Save it.
     *
     * @param  array<string, mixed>  $block
     *
     * @throws PageChangeRefused
     */
    public function handle(Workspace $workspace, User $user, string $name, array $block): PageSection
    {
        return PageSection::query()->create(['workspace_id' => $workspace->id, 'created_by' => $user->id, 'name' => $name, 'block' => $this->schema->section($block)]);
    }
}
