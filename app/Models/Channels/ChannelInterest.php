<?php

declare(strict_types=1);

namespace App\Models\Channels;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A person who asked to hear when a channel opens.
 *
 * @property ?CarbonImmutable $notified_at
 */
#[Fillable(['kind', 'workspace_id', 'user_id', 'notified_at'])]
class ChannelInterest extends Model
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
        return ['notified_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
