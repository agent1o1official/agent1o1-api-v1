<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether one messaging channel is offered across the platform, and the note people see.
 *
 * @property ChannelKind $kind
 * @property ChannelStatus $status
 * @property ?string $message
 */
#[Fillable(['kind', 'status', 'message'])]
class ChannelSetting extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => ChannelKind::class, 'status' => ChannelStatus::class];
    }
}
