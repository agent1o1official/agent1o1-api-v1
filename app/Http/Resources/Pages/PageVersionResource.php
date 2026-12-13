<?php

declare(strict_types=1);

namespace App\Http\Resources\Pages;

use App\Models\Pages\PageVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A saved page version; its content only when one version is read.
 *
 * @mixin PageVersion
 */
final class PageVersionResource extends JsonResource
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
            'number' => $this->number,
            'kind' => $this->kind,
            'label' => $this->label,
            'created_by' => $this->created_by,
            'content' => $this->when($request->route('version') !== null, fn (): array => $this->content),
            'variant_content' => $this->when($request->route('version') !== null, fn (): ?array => $this->variant_content),
            'created_at' => $this->created_at,
        ];
    }
}
