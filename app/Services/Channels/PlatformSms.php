<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Enums\Channels\ChannelAccountStatus;
use App\Enums\Channels\ChannelKind;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelIdentity;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The platform's own Twilio number, shared by every workspace without one: a member links their mobile once, and their texts reach the workspace they last worked in.
 *
 * Each workspace gets a hidden account that only remembers who linked; the
 * number and its login always come from config, so rotating them is one change.
 */
final class PlatformSms
{
    /** Determine whether the platform has a number set up. */
    public function isConfigured(): bool
    {
        return array_all(['account_sid', 'auth_token', 'phone_number'], fn (string $key): bool => $this->credential($key) !== '');
    }

    /** Determine whether an account is a hidden one on the shared number. */
    public function isPlatform(ChannelAccount $account): bool
    {
        return $account->kind === ChannelKind::Sms && ($account->settings['platform'] ?? false) === true;
    }

    /** Get one of the shared number's credentials. */
    public function credential(string $key): string
    {
        return Cast::string(config("channels.sms.platform.{$key}"));
    }

    /** Get the workspace's hidden account on the shared number, made on first use. */
    public function accountFor(Workspace $workspace, User $user): ChannelAccount
    {
        return ChannelAccount::query()->firstOrCreate(['kind' => ChannelKind::Sms, 'external_id' => 'platform:'.substr(hash_hmac('sha256', $workspace->id, config()->string('app.key')), 0, 16)], [
            'workspace_id' => $workspace->id,
            'name' => Cast::string(config('channels.sms.platform.name')) ?: config()->string('app.name'),
            'settings' => ['platform' => true],
            'webhook_secret' => Str::random(64),
            'destination' => Cast::string(config('channels.sms.platform.destination')) ?: null,
            'status' => ChannelAccountStatus::Active,
            'created_by' => $user->id,
        ]);
    }

    /** Determine whether a number is linked on the shared number to someone else. */
    public function linkedToSomeoneElse(string $phone, User $user): bool
    {
        return $this->linked($phone)->where('user_id', '!=', $user->id)->exists();
    }

    /** Find the account a text to the shared number is for: the sender's, in the workspace they last worked in; null when unlinked or over their limits. */
    public function accountForSender(string $phone): ?ChannelAccount
    {
        if ($phone === '' || ! $this->withinLimits($phone)) {
            return null;
        }

        $identities = $this->linked($phone)->with(['account', 'user'])->get();
        $current = $identities->first()?->user?->current_workspace_id;

        return ($identities->first(fn (ChannelIdentity $identity): bool => $identity->account->workspace_id === $current) ?? $identities->sortByDesc('updated_at')->first())?->account;
    }

    /**
     * Get the linked identities of a number on the shared number.
     *
     * @return Builder<ChannelIdentity>
     */
    private function linked(string $phone): Builder
    {
        return ChannelIdentity::query()->where('external_user_id', $phone)->whereNotNull('user_id')
            ->whereHas('account', fn (Builder $query): Builder => $query->where('kind', ChannelKind::Sms)->where('settings->platform', true)->where('status', ChannelAccountStatus::Active));
    }

    /** Count a text against the sender's per-minute and per-hour limits. */
    private function withinLimits(string $phone): bool
    {
        $minute = "platform-sms:minute:{$phone}";
        $hour = "platform-sms:hour:{$phone}";

        if (RateLimiter::tooManyAttempts($minute, config()->integer('channels.sms.platform.per_minute')) || RateLimiter::tooManyAttempts($hour, config()->integer('channels.sms.platform.per_hour'))) {
            return false;
        }

        RateLimiter::hit($minute, 60);
        RateLimiter::hit($hour, 3600);

        return true;
    }
}
