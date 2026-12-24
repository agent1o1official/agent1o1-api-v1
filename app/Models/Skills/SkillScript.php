<?php

declare(strict_types=1);

namespace App\Models\Skills;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/** A helper script stored with a skill for a deterministic computation; it isn't run automatically. */
#[Fillable(['skill_id', 'name', 'description', 'language', 'code', 'is_enabled'])]
class SkillScript extends Model
{
    use HasUuids;

    public const array LANGUAGES = ['python', 'javascript', 'typescript', 'bash'];

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'description' => null,
        'is_enabled' => true,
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
        return ['is_enabled' => 'boolean'];
    }
}
