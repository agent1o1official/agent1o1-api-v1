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

/** Save a Playbook, an agent or a page as one of the workspace's templates, without any connected account. */
final readonly class SaveAsTemplate
{
    public function __construct(private TemplateSnapshots $snapshots, private CreateTemplate $create) {}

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

        return $this->create->handle(
            $source->workspace_id,
            $user,
            $type,
            filled($details['name'] ?? null) ? (string) $details['name'] : $name,
            $content,
            [
                ...$details,
                'description' => $details['description'] ?? $description,
                'icon' => $details['icon'] ?? ($source instanceof Agent ? $source->icon : null),
                'color' => $details['color'] ?? ($source instanceof Agent ? $source->color : null),
            ],
            $source,
        );
    }
}
