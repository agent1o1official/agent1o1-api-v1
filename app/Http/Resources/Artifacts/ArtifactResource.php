<?php

declare(strict_types=1);

namespace App\Http\Resources\Artifacts;

use App\Models\Artifacts\Artifact;
use App\Models\Artifacts\ArtifactShare;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;
use Override;

/**
 * One version of a piece of work, with a short-lived preview link when a browser can show it, and its versions and shares when loaded.
 *
 * @mixin Artifact
 */
final class ArtifactResource extends JsonResource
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
            'group_id' => $this->group_id,
            'version' => $this->version,
            'title' => $this->title,
            'filename' => $this->filename,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'kind' => $this->kind->value,
            'origin' => $this->origin->value,
            'access' => $this->access->value,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'sources' => $this->sources ?? [],
            'created_by' => $this->created_by,
            'preview_url' => $this->isPreviewable() ? URL::temporarySignedRoute('internal.artifacts.preview', now()->addMinutes(config()->integer('artifacts.preview_minutes')), ['artifact' => $this->id]) : null,
            'versions' => $this->whenLoaded('versions', fn (): array => $this->versions->map(fn (Artifact $version): array => ['id' => $version->id, 'version' => $version->version, 'size' => $version->size, 'created_at' => $version->created_at])->all()),
            'shares' => $this->whenLoaded('shares', fn (): array => $this->shares->map(fn (ArtifactShare $share): array => ['user_id' => $share->user_id, 'name' => $share->user->name])->all()),
            'created_at' => $this->created_at,
        ];
    }
}
