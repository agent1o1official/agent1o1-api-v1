<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Enums\Templates\TemplateType;
use App\Models\Auth\User;
use App\Models\Templates\Template;
use App\Services\Templates\TemplateSnapshots;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Add a template to the workspace's own from what it holds, without any private settings. */
final readonly class CreateTemplate
{
    /**
     * Create a new action instance.
     */
    public function __construct(private TemplateSnapshots $snapshots) {}

    /**
     * Create it, noting what it was saved from when it came from something in the workspace.
     *
     * @param  array<string, mixed>  $content
     * @param  array{name?: ?string, description?: ?string, category?: ?string, icon?: ?string, color?: ?string}  $details
     */
    public function handle(string $workspaceId, User $user, TemplateType $type, string $name, array $content, array $details = [], ?Model $source = null): Template
    {
        return Template::query()->create([
            'workspace_id' => $workspaceId,
            'type' => $type,
            'name' => $name,
            'slug' => $this->slug($workspaceId, $name),
            'description' => $details['description'] ?? null,
            'category' => $details['category'] ?? null,
            'icon' => $details['icon'] ?? null,
            'color' => $details['color'] ?? null,
            'content' => $this->snapshots->clean($content),
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'created_by' => $user->id,
        ]);
    }

    /** Get a slug unique among the workspace's templates. */
    private function slug(string $workspaceId, string $name): string
    {
        $base = Str::slug($name) ?: 'template';
        $slug = $base;

        for ($number = 2; Template::withTrashed()->where('workspace_id', $workspaceId)->where('slug', $slug)->exists(); $number++) {
            $slug = "{$base}-{$number}";
        }

        return $slug;
    }
}
