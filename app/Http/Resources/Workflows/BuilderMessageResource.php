<?php

declare(strict_types=1);

namespace App\Http\Resources\Workflows;

use App\Models\Ai\ModelCatalog;
use App\Models\Workflows\WorkflowBuilderMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A builder chat message.
 *
 * @mixin WorkflowBuilderMessage
 */
final class BuilderMessageResource extends JsonResource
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
            'session_id' => $this->session_id,
            'role' => $this->role,
            'mode' => $this->mode->value,
            'content' => $this->content,
            'actions' => $this->actions,
            'context' => $this->context,
            'attachments' => $this->attachments ?? [],
            'processing_status' => $this->processing_status->value,
            'error_message' => $this->error_message,
            'user_id' => $this->user_id,
            'draft_version_id' => $this->draft_version_id,
            'model' => $this->whenLoaded('modelCatalog', fn (): ?array => $this->modelCatalog instanceof ModelCatalog ? $this->answeredBy($this->modelCatalog) : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Describe the model that answered; the builder's own keeps its brand private.
     *
     * @return array{id: string, slug: string, display_name: string, brand: ?string, is_default: bool}
     */
    private function answeredBy(ModelCatalog $model): array
    {
        return [
            'id' => $model->id,
            'slug' => $model->slug,
            'display_name' => $model->display_name,
            'brand' => $model->is_internal ? null : $model->brand,
            'is_default' => $model->is_internal,
        ];
    }
}
