<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change a super admin made, chained to the one before it so a changed or removed entry shows; append-only.
 *
 * @property ?array<string, mixed> $before
 * @property ?array<string, mixed> $after
 * @property ?int $sequence
 * @property ?string $previous_hash
 * @property ?string $hash
 * @property ?CarbonImmutable $created_at
 * @property-read ?SuperAdmin $admin
 */
#[Fillable(['super_admin_id', 'actor_label', 'action', 'subject_type', 'subject_id', 'before', 'after', 'reason', 'ip_address', 'user_agent', 'request_id', 'sequence', 'previous_hash', 'hash'])]
class SuperAdminAuditLog extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    /**
     * Get the super admin who made the change.
     *
     * @return BelongsTo<SuperAdmin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(SuperAdmin::class, 'super_admin_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'sequence' => 'integer'];
    }
}
