<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Enums\Channels\ChannelBadge;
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
 * @property bool $show_launch_date whether the app shows when a coming channel opens
 * @property ?string $launch_changelog_entry_id the changelog entry published when the scheduled launch happens
 * @property ?int $default_monthly_credits the most credits an agent may spend a month on this channel when its deployment sets none
 * @property ?list<string> $allowed_plan_ids the plans whose workspaces may use it; null for every plan
 * @property ?string $tagline a line shown under its name in the app
 * @property ?list<string> $planned what is coming to it next, shown in the app
 * @property ?ChannelBadge $badge
 * @property ?CarbonImmutable $badge_until
 * @property ?int $sort_order where it sits in the app's list; unset ones follow in their usual order
 */
#[Fillable(['kind', 'status', 'message', 'auto_pause', 'paused_by_system', 'scheduled_status', 'scheduled_for', 'scheduled_by', 'show_launch_date', 'default_monthly_credits', 'launch_changelog_entry_id', 'allowed_plan_ids', 'tagline', 'planned', 'badge', 'badge_until', 'sort_order'])]
class ChannelSetting extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'enabled', 'message' => null, 'auto_pause' => false, 'paused_by_system' => false, 'scheduled_status' => null, 'scheduled_for' => null, 'scheduled_by' => null, 'show_launch_date' => false, 'default_monthly_credits' => null];

    /** Get its badge while it lasts. */
    public function currentBadge(): ?ChannelBadge
    {
        return $this->badge_until === null || $this->badge_until->isFuture() ? $this->badge : null;
    }

    /** Determine whether a workspace on the plan may use it. */
    public function allowsPlan(?string $planId): bool
    {
        return $this->allowed_plan_ids === null || $this->allowed_plan_ids === [] || ($planId !== null && in_array($planId, $this->allowed_plan_ids, true));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['show_launch_date' => 'boolean', 'allowed_plan_ids' => 'array', 'planned' => 'array', 'badge' => ChannelBadge::class, 'badge_until' => 'datetime', 'sort_order' => 'integer', 'default_monthly_credits' => 'integer', 'kind' => ChannelKind::class, 'status' => ChannelStatus::class, 'auto_pause' => 'boolean', 'paused_by_system' => 'boolean', 'scheduled_for' => 'datetime'];
    }
}
