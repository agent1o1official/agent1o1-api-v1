<?php

declare(strict_types=1);

namespace App\Http\Resources\Workflows;

use App\Models\Auth\User;
use App\Models\Workflows\WorkflowBuilderDraftVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A builder draft snapshot, without its graph.
 *
 * @mixin WorkflowBuilderDraftVersion
 */
final class BuilderDraftVersionResource extends JsonResource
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
            'label' => $this->label,
            'triggered_by' => $this->whenLoaded('triggeredBy', fn (): ?array => $this->triggeredBy instanceof User ? ['id' => $this->triggeredBy->id, 'name' => $this->triggeredBy->name] : null),
            'created_at' => $this->created_at,
        ];
    }
}
