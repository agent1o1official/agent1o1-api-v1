<?php

declare(strict_types=1);

namespace App\Http\Resources\Agents;

use App\Models\Agents\AgentEvalSuite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * An eval suite, with its cases when loaded.
 *
 * @mixin AgentEvalSuite
 */
final class EvalSuiteResource extends JsonResource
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
            'agent_id' => $this->agent_id,
            'name' => $this->name,
            'description' => $this->description,
            'run_on_publish' => $this->run_on_publish,
            'cases' => EvalCaseResource::collection($this->whenLoaded('cases')),
            'created_at' => $this->created_at,
        ];
    }
}
