<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Enums\Auth\AuthEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in an account's security log.
 *
 * @property AuthEvent $event
 * @property ?array<string, mixed> $context
 * @property ?string $email
 * @property ?CarbonImmutable $created_at
 */
#[Fillable(['user_id', 'email', 'event', 'ip_address', 'user_agent', 'context'])]
#[Table(name: 'auth_events')]
class AuthEventLog extends Model
{
    use HasUuids;

    public const null UPDATED_AT = null;

    /**
     * Get the account the entry is about.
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
            'event' => AuthEvent::class,
            'context' => 'array',
        ];
    }
}
