<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Enums\Templates\TemplateType;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Templates\Template;
use App\Models\Workflows\Workflow;
use App\Services\Templates\TemplateSnapshots;
use Illuminate\Support\Str;

/** Save a Playbook, an agent or a page as one of the workspace's templates, without any connected account. */
final readonly class SaveAsTemplate
{
    public function __construct(private TemplateSnapshots $snapshots) {}

    /**
     * Save it.
     *
     * @param  array{name?: ?string, description?: ?string, category?: ?string, icon?: ?string, color?: ?string}  $details
     */
    public function handle(Workflow|Agent|Page $source, User $user, array $details = []): Template
    {
        [$type, $content, $name, $description] = match (true) {
            $source instanceof Workflow => [TemplateType::Workflow, $this->snapshots->workflow($source), $source->name, $source->description],
            $source instanceof Agent => [TemplateType::Agent, $this->snapshots->agent($source), $source->name, $source->description],
            $source instanceof Page => [TemplateType::Page, $this->snapshots->page($source), $source->name, $source->description],
        };
        $name = filled($details['name'] ?? null) ? (string) $details['name'] : $name;

        return Template::query()->create([
            'workspace_id' => $source->workspace_id,
            'type' => $type,
            'name' => $name,
            'slug' => $this->slug($source->workspace_id, $name),
            'description' => $details['description'] ?? $description,
            'category' => $details['category'] ?? null,
            'icon' => $details['icon'] ?? null,
            'color' => $details['color'] ?? null,
            'content' => $content,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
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
