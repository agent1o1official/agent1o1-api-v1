<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A message super admins send to many members at once, to their bell and by email as each person's settings allow.
 *
 * @property ?array<string, mixed> $audience
 * @property string $status
 * @property ?CarbonImmutable $scheduled_at
 */
#[Fillable(['name', 'category', 'subject', 'body', 'action_label', 'action_url', 'audience', 'status', 'scheduled_at', 'started_at', 'finished_at', 'recipient_count', 'sent_count', 'failed_count', 'created_by', 'recalled_at'])]
class BroadcastCampaign extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['audience' => 'array', 'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'recipient_count' => 'integer', 'sent_count' => 'integer', 'failed_count' => 'integer', 'recalled_at' => 'datetime'];
    }
}
