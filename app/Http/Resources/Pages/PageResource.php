<?php

declare(strict_types=1);

namespace App\Http\Resources\Pages;

use App\Models\Pages\Page;
use App\Services\Pages\PageSchema;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A page's draft and settings; one page read on its own also lists what stops it publishing.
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
        return [
            'id' => $this->id,
            'workflow_id' => $this->workflow_id,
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
            'issues' => $this->when($request->route('page') !== null && $this->resource instanceof Page, fn (): array => resolve(PageSchema::class)->issues($this->content, $this->workflow)),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
