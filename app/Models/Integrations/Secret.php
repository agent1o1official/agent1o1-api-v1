<?php

declare(strict_types=1);

namespace App\Models\Integrations;

use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A named value a workspace's steps can use, such as an API key, stored encrypted.
 *
 * A secret's value is never shown again after it is saved; a plain variable's is.
 *
 * @property ?CarbonImmutable $last_used_at
 */
#[Fillable(['workspace_id', 'created_by', 'key', 'description', 'value', 'is_secret'])]
#[Hidden(['value'])]
class Secret extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'description' => null,
        'is_secret' => true,
        'last_used_at' => null,
    ];

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
            'is_secret' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }
}
