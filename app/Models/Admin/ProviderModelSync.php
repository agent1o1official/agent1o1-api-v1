<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\ProviderModelSyncStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Admin\ProviderModelSyncFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to read a provider's model list, with what it found. A failed
 * attempt keeps a trimmed error that never contains a key.
 *
 * @property string $id
 * @property ?CarbonImmutable $created_at
 * @property string $provider
 * @property ProviderModelSyncStatus $status
 * @property string $trigger
 * @property ?string $super_admin_id
 * @property int $found_count
 * @property int $new_count
 * @property int $changed_count
 * @property int $missing_count
 * @property int $price_changed_count
 * @property ?string $error
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 */
#[Fillable(['provider', 'status', 'trigger', 'super_admin_id', 'found_count', 'new_count', 'changed_count', 'missing_count', 'price_changed_count', 'error', 'started_at', 'finished_at'])]
class ProviderModelSync extends Model
{
    /** @use HasFactory<ProviderModelSyncFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProviderModelSyncStatus::class,
            'found_count' => 'integer',
            'new_count' => 'integer',
            'changed_count' => 'integer',
            'missing_count' => 'integer',
            'price_changed_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<SuperAdmin, $this>
     */
    public function superAdmin(): BelongsTo
    {
        return $this->belongsTo(SuperAdmin::class);
    }
}
