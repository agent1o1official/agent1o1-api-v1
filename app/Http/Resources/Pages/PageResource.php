<?php

declare(strict_types=1);

namespace App\Http\Resources\Pages;

use App\Models\Pages\Page;
use App\Models\Workflows\Workflow;
use App\Services\Pages\PageBranding;
use App\Services\Pages\PageSchema;
use App\Services\Pages\PageSharePreview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A page's draft and settings, with the Playbook it runs and what stops it publishing; one page read on its own also has its link card and whether its plan can hide the badge.
 *
 * @mixin Page
 */
final class PageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        $page = $this->resource;
        $alone = $page instanceof Page && $request->route('page') !== null;
        $detailed = $alone || ($page instanceof Page && $page->relationLoaded('workflow'));

        return [
            'id' => $this->id,
            'workflow_id' => $this->workflow_id,
            'workflow' => $this->when($detailed, fn (): ?array => $this->workflowSummary()),
            'name' => $this->name,
            'description' => $this->description,
            'content' => $this->content,
            'variant_content' => $this->variant_content,
            'variant_split' => $this->variant_split,
            'draft_revision' => $this->draft_revision,
            'access' => $this->access->value,
            'has_password' => $this->password !== null,
            'public_token' => $this->public_token,
            'public_url' => $this->publicUrl(),
            'is_enabled' => $this->is_enabled,
            'max_runs_per_day' => $this->max_runs_per_day,
            'share_title' => $this->share_title,
            'share_description' => $this->share_description,
            'share_image_url' => $this->share_image_url,
            'hide_from_search' => $this->hide_from_search,
            'is_published' => $this->isPublished(),
            'is_testing_variant' => $this->published_variant_content !== null,
            'has_unpublished_changes' => $this->hasUnpublishedChanges(),
            'published_at' => $this->published_at,
            'publisher' => $this->when($alone, fn (): ?array => $this->publisher === null ? null : ['id' => $this->publisher->id, 'name' => $this->publisher->name]),
            'can_remove_branding' => $this->when($alone, fn (): bool => $page instanceof Page && resolve(PageBranding::class)->canRemove($page)),
            'share_preview' => $this->when($alone, fn (): ?array => $page instanceof Page ? resolve(PageSharePreview::class)->for($page) : null),
            'runs_count' => $this->whenCounted('runs'),
            'last_run_at' => $this->whenHas('last_run_at'),
            'issues' => $this->when($detailed, fn (): array => resolve(PageSchema::class)->issues($this->content, $this->workflow)),
            'variant_issues' => $this->when($detailed, fn (): array => $this->variant_content === null ? [] : resolve(PageSchema::class)->issues($this->variant_content, $this->workflow)),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Get the Playbook it runs, and whether it can run now.
     *
     * @return ?array{id: string, name: string, is_published: bool, is_trashed: bool}
     */
    private function workflowSummary(): ?array
    {
        $workflow = $this->workflow;

        return $workflow instanceof Workflow ? ['id' => $workflow->id, 'name' => $workflow->name, 'is_published' => $workflow->isPublished(), 'is_trashed' => $workflow->trashed()] : null;
    }
}
