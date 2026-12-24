<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Models\Discovery;

use App\Models\Admin\ProviderListing;
use App\Models\Ai\ModelCatalog;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A staged provider model. The suggested catalog entry and sibling count
 * are worked out once per request by the controller and set on the model
 * (as the `suggestedCatalog` relation and a `sibling_count` attribute).
 *
 * @mixin ProviderListing
 */
class ProviderModelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'model_id' => $this->model_id,
            'canonical_key' => $this->canonical_key,
            'display_name' => $this->display_name,
            'brand' => $this->brand,
            'kind' => $this->kind->value,
            'context_window' => $this->context_window,
            'max_output_tokens' => $this->max_output_tokens,
            'input_modalities' => $this->input_modalities,
            'output_modalities' => $this->output_modalities,
            'capabilities' => $this->capabilities,
            'pricing' => $this->pricing,
            'is_free' => $this->is_free,
            'enriched_from' => $this->enriched_from,
            'status' => $this->status(Cast::int(config('model_discovery.new_window_days', 7))),
            'linked_catalog' => $this->when($this->model_catalog_id !== null, fn (): ?array => $this->catalogSummary($this->modelCatalog)),
            'suggested_catalog' => $this->whenLoaded('suggestedCatalog', fn (): ?array => $this->catalogSummary($this->suggestedCatalogOf())),
            'sibling_count' => $this->when($this->hasAttribute('sibling_count'), fn (): int => Cast::int($this->getAttribute('sibling_count'))),
            'first_seen_at' => $this->first_seen_at,
            'last_seen_at' => $this->last_seen_at,
            'missing_since' => $this->missing_since,
            'ignored_at' => $this->ignored_at,
            'ignored_by' => $this->ignored_by,
        ];
    }

    /**
     * @return array{id: string, slug: string, display_name: string, is_active: bool}|null
     */
    private function catalogSummary(?ModelCatalog $catalog): ?array
    {
        return $catalog instanceof ModelCatalog ? [
            'id' => $catalog->id,
            'slug' => $catalog->slug,
            'display_name' => $catalog->display_name,
            'is_active' => $catalog->is_active,
        ] : null;
    }

    /** Get the catalogue entry the controller suggested for this model, if any. */
    private function suggestedCatalogOf(): ?ModelCatalog
    {
        $catalog = $this->resource instanceof ProviderListing ? $this->resource->getRelation('suggestedCatalog') : null;

        return $catalog instanceof ModelCatalog ? $catalog : null;
    }
}
