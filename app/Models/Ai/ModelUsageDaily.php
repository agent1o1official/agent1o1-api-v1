<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One day of a workspace's AI calls to one model: how many, the tokens, and what they cost the platform.
 *
 * Rebuilt from the call log by ai-usage:rollup.
 *
 * @property CarbonImmutable $date
 * @property float $provider_cost_usd
 */
#[Fillable(['date', 'workspace_id', 'provider', 'model', 'own_key', 'calls', 'failed_calls', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'reasoning_tokens', 'provider_cost_usd'])]
#[Table(name: 'model_usage_daily')]
class ModelUsageDaily extends Model
{
    use HasUuids;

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
            'date' => 'date',
            'own_key' => 'boolean',
            'calls' => 'integer',
            'failed_calls' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cache_read_tokens' => 'integer',
            'cache_write_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'provider_cost_usd' => 'float',
        ];
    }
}
