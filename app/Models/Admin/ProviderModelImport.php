<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\ProviderModelImportStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Admin\ProviderModelImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One import of discovered models into the catalog, and its progress. See
 * `ProviderModelImporter`.
 *
 * @property string $id
 * @property ?CarbonImmutable $created_at
 * @property ?string $super_admin_id
 * @property ProviderModelImportStatus $status
 * @property array<string, mixed> $options
 * @property array<string, mixed> $selection
 * @property string $reason
 * @property int $total
 * @property int $processed
 * @property int $created
 * @property int $attached
 * @property int $skipped
 * @property int $failed
 * @property ?list<array<string, mixed>> $results
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 */
#[Fillable(['super_admin_id', 'status', 'options', 'selection', 'reason', 'total', 'processed', 'created', 'attached', 'skipped', 'failed', 'results', 'started_at', 'finished_at'])]
class ProviderModelImport extends Model
{
    /** @use HasFactory<ProviderModelImportFactory> */
    use HasFactory, HasUuids;

    /**
     * The most per-model outcomes kept on the row.
     */
    public const int MAX_RESULTS = 1000;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProviderModelImportStatus::class,
            'options' => 'array',
            'selection' => 'array',
            'total' => 'integer',
            'processed' => 'integer',
            'created' => 'integer',
            'attached' => 'integer',
            'skipped' => 'integer',
            'failed' => 'integer',
            'results' => 'array',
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
