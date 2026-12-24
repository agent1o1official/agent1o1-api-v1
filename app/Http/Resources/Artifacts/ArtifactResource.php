<?php

declare(strict_types=1);

namespace App\Http\Resources\Artifacts;

use App\Data\Artifacts\FileChat;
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
    private bool $showsChat = false;

    private ?FileChat $chat = null;

    /** Show which agent and chat the file came from, or that it came from none. */
    public function withChat(?FileChat $chat): self
    {
        $this->showsChat = true;
        $this->chat = $chat;

        return $this;
    }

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
            'agent' => $this->when($this->showsChat, fn (): ?array => $this->chat instanceof FileChat ? ['id' => $this->chat->agentId, 'name' => $this->chat->agentName, 'icon' => $this->chat->agentIcon, 'color' => $this->chat->agentColor] : null),
            'chat' => $this->when($this->showsChat, fn (): ?array => $this->chat?->chatId === null ? null : ['id' => $this->chat->chatId, 'title' => $this->chat->chatTitle]),
            'preview_url' => $this->resource instanceof Artifact ? $this->previewUrl($this->resource) : null,
            'versions' => $this->whenLoaded('versions', fn (): array => $this->versions->map(fn (Artifact $version): array => [
                'id' => $version->id,
                'version' => $version->version,
                'filename' => $version->filename,
                'size' => $version->size,
                'origin' => $version->origin->value,
                'created_by' => $version->created_by,
                'preview_url' => $this->previewUrl($version),
                'created_at' => $version->created_at,
            ])->all()),
            'shares' => $this->whenLoaded('shares', fn (): array => $this->shares->map(fn (ArtifactShare $share): array => ['user_id' => $share->user_id, 'name' => $share->user->name])->all()),
            'created_at' => $this->created_at,
        ];
    }

    /** Get a short-lived link that shows a version in the browser, or null when it can't. */
    private function previewUrl(Artifact $version): ?string
    {
        return $version->isPreviewable()
            ? URL::temporarySignedRoute('internal.artifacts.preview', now()->addMinutes(config()->integer('artifacts.preview_minutes')), ['artifact' => $version->id])
            : null;
    }
}
