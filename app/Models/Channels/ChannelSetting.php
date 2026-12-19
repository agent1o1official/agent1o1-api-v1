<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Enums\Channels\ChannelKind;
use App\Enums\Channels\ChannelStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Whether one messaging channel is offered across the platform, and the note people see.
 *
 * @property ChannelKind $kind
 * @property ChannelStatus $status
 * @property ?string $message
 * @property bool $auto_pause whether it goes into maintenance by itself when its messages keep failing
 * @property bool $paused_by_system
 * @property ?string $scheduled_status
 * @property ?CarbonImmutable $scheduled_for
 * @property ?string $launch_changelog_entry_id the changelog entry published when the scheduled launch happens
 * @property ?int $default_monthly_credits the most credits an agent may spend a month on this channel when its deployment sets none
 */
#[Fillable(['kind', 'status', 'message', 'auto_pause', 'paused_by_system', 'scheduled_status', 'scheduled_for', 'scheduled_by', 'default_monthly_credits', 'launch_changelog_entry_id'])]
class ChannelSetting extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'enabled', 'message' => null, 'auto_pause' => false, 'paused_by_system' => false, 'scheduled_status' => null, 'scheduled_for' => null, 'scheduled_by' => null, 'default_monthly_credits' => null];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['default_monthly_credits' => 'integer', 'kind' => ChannelKind::class, 'status' => ChannelStatus::class, 'auto_pause' => 'boolean', 'paused_by_system' => 'boolean', 'scheduled_for' => 'datetime'];
    }
}
