<?php

declare(strict_types=1);

namespace App\Models\Skills;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/** A template, checklist or example a skill's instructions point to. */
#[Fillable(['skill_id', 'title', 'content', 'sort_order'])]
class SkillReference extends Model
{
    use HasUuids;

    public const int CONTENT_MAX_LENGTH = 100000;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'sort_order' => 0,
    ];

    /**
     * Get the skill.
     *
     * @return BelongsTo<Skill, $this>
     */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }
}
