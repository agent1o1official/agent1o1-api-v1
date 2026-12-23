<?php

declare(strict_types=1);

namespace App\Models\Channels;

use App\Enums\Channels\ChannelAccountStatus;
use App\Enums\Channels\ChannelKind;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A bot, number or app connected to a messaging service, and where its messages go by default.
 *
 * @property ChannelKind $kind
 * @property string $app_key tells apart the apps connected to one Slack team: the bot of a member's own app, empty for the platform's
 * @property ?array<string, mixed> $credentials
 * @property ?array<string, mixed> $settings
 * @property ChannelAccountStatus $status
 * @property-read Workspace $workspace
 * @property-read ?User $creator
 */
#[Fillable(['workspace_id', 'kind', 'name', 'external_id', 'app_key', 'credentials', 'settings', 'webhook_secret', 'destination', 'destination_id', 'status', 'created_by'])]
#[Hidden(['credentials', 'webhook_secret'])]
class ChannelAccount extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'active', 'app_key' => ''];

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
     * Get who connected it.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the people who wrote to it.
     *
     * @return HasMany<ChannelIdentity, $this>
     */
    public function identities(): HasMany
    {
        return $this->hasMany(ChannelIdentity::class, 'account_id');
    }

    /**
     * Get its conversations.
     *
     * @return HasMany<ChannelConversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(ChannelConversation::class, 'account_id');
    }

    /** Get a credential. */
    public function credential(string $key): ?string
    {
        $value = $this->credentials[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Determine whether it runs on the platform's own app or number rather than the member's. */
    public function usesPlatformApp(): bool
    {
        return in_array($this->kind, [ChannelKind::Teams, ChannelKind::Discord], true) || ($this->settings['platform'] ?? false) === true;
    }

    /** Determine whether it was connected with keys the member pasted in. */
    public function hasOwnKeys(): bool
    {
        return in_array($this->kind, [ChannelKind::Telegram, ChannelKind::WhatsApp, ChannelKind::Slack, ChannelKind::Sms], true) && ! $this->usesPlatformApp();
    }

    /** Determine whether it takes and sends messages. */
    public function isActive(): bool
    {
        return $this->status === ChannelAccountStatus::Active;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ChannelKind::class,
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'status' => ChannelAccountStatus::class,
        ];
    }
}
