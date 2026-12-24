<?php

declare(strict_types=1);

namespace App\Http\Resources\Skills;

use App\Models\Skills\SkillScript;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a skill script.
 *
 * @mixin SkillScript
 */
final class SkillScriptResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'skill_id' => $this->skill_id,
            'name' => $this->name,
            'description' => $this->description,
            'language' => $this->language,
            'code' => $this->code,
            'is_enabled' => $this->is_enabled,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
