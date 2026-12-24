<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Enums\Channels\DevicePlatform;
use App\Models\Auth\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A member's phone, browser or desktop app: where pushes go, and for the desktop app its own live channel.
 *
 * @property DevicePlatform $platform
 * @property bool $push_enabled
 * @property ?CarbonImmutable $last_seen_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'platform', 'name', 'push_token', 'push_enabled', 'app_version', 'last_seen_at'])]
#[Hidden(['push_token'])]
class Device extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['push_enabled' => true];

    /**
     * Get its owner.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform' => DevicePlatform::class,
            'push_enabled' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }
}
