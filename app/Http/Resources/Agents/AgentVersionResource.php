<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Agents\AgentVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A published agent version; the snapshot only when asked for one version.
 *
 * @mixin AgentVersion
 */
final class AgentVersionResource extends JsonResource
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
            'version' => $this->version,
            'note' => $this->note,
            'published_by' => $this->published_by,
            'snapshot' => $this->when($request->route('version') !== null, fn (): array => $this->snapshot),
            'created_at' => $this->created_at,
        ];
    }
}
