<?php

declare(strict_types=1);

namespace App\Models\Integrations;

use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A node a workspace described itself: its settings and output, for the builder to show.
 *
 * Custom nodes can't run yet.
 *
 * @property array<string, mixed> $config_schema
 * @property ?array<string, mixed> $input_schema
 * @property ?array<string, mixed> $output_schema
 * @property-read ?NodeCategory $category
 */
#[Fillable(['workspace_id', 'category_id', 'created_by', 'type', 'name', 'description', 'icon', 'color', 'config_schema', 'input_schema', 'output_schema', 'credential_type', 'is_active'])]
class CustomNode extends Model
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
        'icon' => null,
        'color' => null,
        'input_schema' => null,
        'output_schema' => null,
        'credential_type' => null,
        'is_active' => true,
    ];

    /**
     * Get the category it is listed under.
     *
     * @return BelongsTo<NodeCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(NodeCategory::class);
    }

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
            'config_schema' => 'array',
            'input_schema' => 'array',
            'output_schema' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
