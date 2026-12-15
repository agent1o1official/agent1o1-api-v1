<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Enums\Auth\DataExportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * Someone's request to download their data, and the file made for it.
 *
 * @property DataExportStatus $status
 * @property ?int $size
 * @property ?CarbonImmutable $expires_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'status', 'disk', 'path', 'size', 'expires_at'])]
class DataExport extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'pending', 'disk' => null, 'path' => null, 'size' => null, 'expires_at' => null];

    /**
     * Get whose data it is.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Determine whether its file can be downloaded now. */
    public function isDownloadable(): bool
    {
        return $this->status === DataExportStatus::Ready && ($this->expires_at?->isFuture() ?? false);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => DataExportStatus::class, 'size' => 'integer', 'expires_at' => 'datetime'];
    }
}
