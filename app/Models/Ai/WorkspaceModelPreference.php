<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Services\Ai\Routing\SeatContextRepository;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Where a workspace wants one model's calls to run: a platform route or its own key, optionally only there.
 *
 * A model without one is routed automatically.
 */
#[Fillable(['workspace_id', 'model_catalog_id', 'model_route_id', 'own_key_provider', 'strict', 'set_by'])]
class WorkspaceModelPreference extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'model_route_id' => null,
        'own_key_provider' => null,
        'strict' => false,
        'set_by' => null,
    ];

    /** Forget the workspace's cached routing whenever it changes. */
    #[Override]
    protected static function booted(): void
    {
        static::saved(function (self $preference): void {
            SeatContextRepository::bump($preference->workspace_id);
        });
        static::deleted(function (self $preference): void {
            SeatContextRepository::bump($preference->workspace_id);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['strict' => 'boolean'];
    }
}
