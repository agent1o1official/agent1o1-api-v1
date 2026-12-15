<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Agents\AgentTool;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A tool on an agent's draft.
 *
 * @mixin AgentTool
 */
final class AgentToolResource extends JsonResource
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
            'kind' => $this->kind->value,
            'ref' => $this->ref,
            'config' => $this->config,
            'exposed_fields' => $this->exposed_fields,
            'rule' => $this->rule,
        ];
    }
}
