<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Carbon\CarbonImmutable;
use Database\Factories\Admin\ProviderModelSavedFilterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A named set of model discovery filters, shared by the admin team.
 *
 * @property string $id
 * @property ?CarbonImmutable $created_at
 * @property string $name
 * @property array<string, mixed> $filters
 * @property ?string $super_admin_id
 */
#[Fillable(['name', 'filters', 'super_admin_id'])]
class ProviderModelSavedFilter extends Model
{
    /** @use HasFactory<ProviderModelSavedFilterFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['filters' => 'array'];
    }

    /**
     * @return BelongsTo<SuperAdmin, $this>
     */
    public function superAdmin(): BelongsTo
    {
        return $this->belongsTo(SuperAdmin::class);
    }
}
