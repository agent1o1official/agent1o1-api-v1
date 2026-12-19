<?php

declare(strict_types=1);

namespace App\Models\Notifications;

use App\Enums\Notifications\ChannelType;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Override;

/**
 * A webhook, Slack or Discord destination a workspace sends notifications to.
 *
 * Its config (the URL, and any headers) is encrypted, since a URL can be the secret.
 *
 * @property ChannelType $type
 * @property array{url: string, headers?: array<string, string>} $config
 * @property ?CarbonImmutable $last_delivered_at
 * @property ?CarbonImmutable $disabled_at
 * @property-read Workspace $workspace
 */
#[Fillable(['workspace_id', 'created_by', 'type', 'name', 'config', 'is_active'])]
#[Hidden(['config', 'signing_secret'])]
class NotificationChannel extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'is_active' => true,
        'consecutive_failures' => 0,
        'last_delivered_at' => null,
        'last_failed_at' => null,
        'last_error' => null,
        'disabled_at' => null,
    ];

    /** Make a new webhook signing secret. */
    public static function newSigningSecret(): string
    {
        return 'whsec_'.Str::random(40);
    }

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the rules that send notifications here.
     *
     * @return HasMany<NotificationRoute, $this>
     */
    public function routes(): HasMany
    {
        return $this->hasMany(NotificationRoute::class);
    }

    /**
     * Get the posts made here.
     *
     * @return HasMany<NotificationDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class);
    }

    /** Give a new channel its signing secret. */
    protected static function booted(): void
    {
        static::creating(function (self $channel): void {
            $channel->signing_secret ??= self::newSigningSecret();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ChannelType::class,
            'config' => 'encrypted:array',
            'signing_secret' => 'encrypted',
            'is_active' => 'boolean',
            'consecutive_failures' => 'integer',
            'last_delivered_at' => 'datetime',
            'last_failed_at' => 'datetime',
            'disabled_at' => 'datetime',
        ];
    }
}
