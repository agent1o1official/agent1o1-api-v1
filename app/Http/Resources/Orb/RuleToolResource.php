<?php

declare(strict_types=1);

namespace App\Http\Resources\Orb;

use App\Data\Orb\RuleTool;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An action a rule can cover, with the member's rule for it everywhere.
 *
 * @property RuleTool $resource
 */
final class RuleToolResource extends JsonResource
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
            'name' => $this->resource->name,
            'title' => $this->resource->title,
            'description' => $this->resource->description,
            'app' => $this->resource->app,
            'effect' => $this->resource->effect->value,
            'can_allow' => $this->resource->canAllow,
            'rule' => $this->resource->rule === null ? null : RuleResource::make($this->resource->rule),
            'narrower_rules' => $this->resource->narrowerRules,
        ];
    }
}
