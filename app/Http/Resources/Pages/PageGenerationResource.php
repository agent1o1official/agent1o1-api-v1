<?php

declare(strict_types=1);

namespace App\Http\Resources\Pages;

use App\Models\Pages\PageGeneration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An AI design request, with its proposed content once done.
 *
 * @mixin PageGeneration
 */
final class PageGenerationResource extends JsonResource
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
            'prompt' => $this->prompt,
            'variant' => $this->variant,
            'keep_theme' => $this->keep_theme,
            'status' => $this->status,
            'content' => $this->content,
            'error' => $this->error,
            'applied_at' => $this->applied_at,
            'created_at' => $this->created_at,
        ];
    }
}
