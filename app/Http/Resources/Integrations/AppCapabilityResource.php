<?php

declare(strict_types=1);

namespace App\Http\Resources\Integrations;

use App\Data\Integrations\AppCapability;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a trigger or an action an app offers.
 *
 * @property AppCapability $resource
 */
final class AppCapabilityResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $capability = $this->resource;

        return [
            'type' => $capability->type,
            'name' => $capability->name,
            'description' => $capability->description,
            'flag' => $capability->flag,
            'flag_note' => $capability->flagNote,
        ];
    }
}
