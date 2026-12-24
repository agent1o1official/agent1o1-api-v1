<?php

declare(strict_types=1);

namespace App\Http\Resources\Ai;

use App\Data\Ai\KeyRemoval;
use App\Models\Ai\AiProviderCredential;
use App\Models\Ai\ModelCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show what removing an AI provider key would do.
 *
 * @property KeyRemoval $resource
 */
final class AiKeyRemovalResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $removal = $this->resource;

        return [
            'replacement' => $removal->replacement instanceof AiProviderCredential ? [
                'id' => $removal->replacement->id,
                'name' => $removal->replacement->name,
                'key_hint' => $removal->replacement->key_hint,
                'scope' => $removal->replacement->scope->value,
            ] : null,
            'unavailable_models' => array_map($this->model(...), $removal->unavailableModels),
            'models_on_platform' => array_map($this->model(...), $removal->modelsOnPlatform),
        ];
    }

    /**
     * Name one model.
     *
     * @return array{id: string, display_name: string}
     */
    private function model(ModelCatalog $model): array
    {
        return ['id' => $model->id, 'display_name' => $model->display_name];
    }
}
