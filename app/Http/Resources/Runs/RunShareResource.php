<?php

declare(strict_types=1);

namespace App\Http\Resources\Runs;

use App\Models\Runs\RunShare;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a run's public link to its workspace, with the URL only while the link opens.
 *
 * @mixin RunShare
 */
final class RunShareResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $active = $this->isActive();

        return [
            'id' => $this->id,
            'run_id' => $this->run_id,
            'url' => $active ? $this->url() : null,
            'active' => $active,
            'show_input' => $this->show_input,
            'show_output' => $this->show_output,
            'show_steps' => $this->show_steps,
            'show_branding' => $this->show_branding,
            'expires_at' => $this->expires_at,
            'revoked_at' => $this->revoked_at,
            'revoked_reason' => $this->revoked_reason,
            'view_count' => $this->view_count,
            'last_viewed_at' => $this->last_viewed_at,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
