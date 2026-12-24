<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Models\Auth\User;
use App\Models\Templates\TemplateCollection;
use App\Models\Workspaces\Workspace;
use Illuminate\Support\Str;

/** Make a workspace's collection of templates. */
final readonly class CreateTemplateCollection
{
    /**
     * Make it, with an address of its own in the workspace.
     *
     * @param  array{name?: ?string, description?: ?string, category?: ?string, icon?: ?string, color?: ?string}  $details
     */
    public function handle(Workspace $workspace, User $user, string $name, array $details): TemplateCollection
    {
        $slug = Str::slug($name) ?: 'collection';

        for ($base = $slug, $number = 2; TemplateCollection::query()->where('workspace_id', $workspace->id)->where('slug', $slug)->exists(); $number++) {
            $slug = "{$base}-{$number}";
        }

        return TemplateCollection::query()->create([...$details, 'workspace_id' => $workspace->id, 'name' => $name, 'slug' => $slug, 'created_by' => $user->id]);
    }
}
