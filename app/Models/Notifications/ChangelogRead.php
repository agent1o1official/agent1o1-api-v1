<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A person having read a changelog entry.
 */
#[Fillable(['changelog_entry_id', 'user_id', 'read_at'])]
#[WithoutTimestamps]
class ChangelogRead extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }
}
