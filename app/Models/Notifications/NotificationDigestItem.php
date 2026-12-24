<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** An email held back for someone's daily summary; deleted once the summary is sent. */
#[Fillable(['user_id', 'workspace_id', 'event_key', 'title', 'body', 'action_url'])]
class NotificationDigestItem extends Model
{
    use HasUuids;
}
