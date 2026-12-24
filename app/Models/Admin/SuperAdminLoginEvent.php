<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a super admin's sign-in history; the email is kept for attempts that matched no account.
 *
 * @property ?array<string, mixed> $context
 * @property-read ?SuperAdmin $admin
 */
#[Fillable(['super_admin_id', 'email_attempted', 'event', 'context', 'ip_address', 'user_agent'])]
class SuperAdminLoginEvent extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    /**
     * Get the super admin.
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
        return ['context' => 'array'];
    }
}
