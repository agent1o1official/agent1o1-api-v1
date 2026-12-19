<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * A message super admins send to many members at once, to their bell and by email as each person's settings allow.
 *
 * @property ?array<string, mixed> $audience
 * @property string $status
 * @property string $channel email, in_app or both
 * @property ?string $notification_summary the shorter text the notification bell shows
 * @property ?CarbonImmutable $scheduled_at
 */
#[Fillable(['name', 'category', 'subject', 'body', 'action_label', 'action_url', 'audience', 'status', 'scheduled_at', 'started_at', 'finished_at', 'recipient_count', 'sent_count', 'failed_count', 'created_by', 'recalled_at', 'channel', 'notification_summary', 'skipped_count'])]
class BroadcastCampaign extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = ['channel' => 'both', 'notification_summary' => null, 'skipped_count' => 0];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['audience' => 'array', 'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'recipient_count' => 'integer', 'sent_count' => 'integer', 'failed_count' => 'integer', 'recalled_at' => 'datetime', 'skipped_count' => 'integer'];
    }
}
