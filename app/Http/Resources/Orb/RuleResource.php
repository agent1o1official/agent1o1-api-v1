<?php

declare(strict_types=1);

namespace App\Http\Resources\Orb;

use App\Models\Orb\Rule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A rule for what Orb may do without asking.
 *
 * @mixin Rule
 */
final class RuleResource extends JsonResource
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
            'tool' => $this->tool,
            'effect' => $this->effect->value,
            'description' => $this->description,
            'destination' => $this->destination,
            'recipients' => $this->recipients ?? [],
            'enabled' => $this->enabled,
            'last_used_at' => $this->last_used_at,
            'created_at' => $this->created_at,
        ];
    }
}
