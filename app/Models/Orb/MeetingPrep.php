<?php

declare(strict_types=1);

namespace App\Models\Orb;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A meeting a prep task was run for, so each meeting is prepared once; moving it makes it new. */
#[Fillable(['task_id', 'event_key', 'title', 'starts_at', 'run_id'])]
#[Table(name: 'orb_meeting_preps')]
class MeetingPrep extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['starts_at' => 'datetime'];
    }
}
