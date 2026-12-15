<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Where someone gets one kind of account-wide notification, or a whole category. Its key is an event, or "category:" and a category. */
#[Fillable(['user_id', 'key', 'in_app', 'email', 'email_digest'])]
class AccountNotificationPreference extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'in_app' => 'boolean',
            'email' => 'boolean',
            'email_digest' => 'boolean',
        ];
    }
}
