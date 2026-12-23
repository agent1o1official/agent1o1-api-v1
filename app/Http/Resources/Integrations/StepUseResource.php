<?php

declare(strict_types=1);

namespace App\Http\Resources\Integrations;

use App\Data\Integrations\StepUse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a workflow that uses an app or a secret; only an app's steps can lack an account.
 *
 * @property StepUse $resource
 */
final class StepUseResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $use = $this->resource;

        return [
            'id' => $use->id,
            'name' => $use->name,
            'count' => $use->count,
            'without_account' => $this->when($use->withoutAccount !== null, $use->withoutAccount),
            'is_live' => $use->isLive,
        ];
    }
}
