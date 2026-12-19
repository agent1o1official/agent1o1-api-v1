<?php

declare(strict_types=1);

namespace App\Models\Agents;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * What an agent's conversations are scored on after they go quiet: criteria to meet, tags to apply and values to pick out.
 *
 * @property bool $enabled
 * @property ?list<array{key: string, name: string, description: string, alert: bool}> $criteria
 * @property ?list<array{name: string, description: string}> $tags
 * @property ?list<array{key: string, name: string, description: string, data_type?: string}> $data_points
 * @property bool $sentiment_affects_grade
 * @property bool $sentiment_enabled
 * @property ?string $sentiment_guidance
 * @property ?string $model_catalog_id the model that grades, instead of the agent's own
 */
#[Fillable(['agent_id', 'enabled', 'criteria', 'tags', 'data_points', 'sentiment_affects_grade', 'sentiment_enabled', 'sentiment_guidance', 'model_catalog_id'])]
#[Table(name: 'agent_scoring_settings')]
class AgentScoringSettings extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['enabled' => false, 'criteria' => null, 'tags' => null, 'data_points' => null, 'sentiment_affects_grade' => false, 'sentiment_enabled' => true, 'sentiment_guidance' => null, 'model_catalog_id' => null];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'criteria' => 'array', 'tags' => 'array', 'data_points' => 'array', 'sentiment_affects_grade' => 'boolean', 'sentiment_enabled' => 'boolean'];
    }
}
