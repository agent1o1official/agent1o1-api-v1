<?php

declare(strict_types=1);

namespace App\Models\Channels;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One change to a channel's status, for its history.
 */
#[Fillable(['kind', 'from_status', 'to_status', 'reason', 'super_admin_id'])]
class ChannelStatusChange extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
