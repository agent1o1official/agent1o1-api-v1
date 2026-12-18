<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Enums\Channels\ChannelAccountStatus;
use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;

/**
 * One shared address for the whole platform (and its aliases): mail from a member's account email reaches their own assistant in the workspace they last worked in.
 *
 * Each workspace gets a hidden account behind it whose plus-address replies come
 * from, so a member who answers a reply lands in the same workspace again.
 */
final class PlatformEmail
{
    /** Determine whether an address is the shared address or one of its aliases. */
    public function isAddress(string $address): bool
    {
        $domain = Cast::string(config('channels.email.inbound_domain'));
        $local = Str::lower(Cast::string(config('channels.email.platform_address')));

        if ($domain === '' || $local === '') {
            return false;
        }

        $locals = [$local, ...array_map(Str::lower(...), Cast::strings(config('channels.email.platform_aliases')))];

        return in_array(Str::lower($address), array_map(fn (string $name): string => "{$name}@{$domain}", $locals), true);
    }

    /** Get the hidden account of the workspace the sender last worked in, made on first use; null when no member has that email. */
    public function accountFor(string $senderEmail): ?ChannelAccount
    {
        $user = User::query()->where('email', Str::lower($senderEmail))->whereNotNull('email_verified_at')->first();
        $workspace = $user instanceof User ? $this->workspaceOf($user) : null;

        if (! $workspace instanceof Workspace) {
            return null;
        }

        $local = Str::lower(Cast::string(config('channels.email.platform_address')));
        $address = "{$local}+".substr(hash_hmac('sha256', $workspace->id, config()->string('app.key')), 0, 12).'@'.Cast::string(config('channels.email.inbound_domain'));

        return ChannelAccount::query()->firstOrCreate(['kind' => ChannelKind::Email, 'external_id' => $address], [
            'workspace_id' => $workspace->id,
            'name' => Cast::string(config('channels.email.platform_name')) ?: config()->string('app.name'),
            'settings' => ['platform' => true],
            'webhook_secret' => Str::random(64),
            'destination' => Cast::string(config('channels.email.platform_destination')) ?: null,
            'status' => ChannelAccountStatus::Active,
            'created_by' => $user->id,
        ]);
    }

    /** Get the member who owns an email on a hidden account's workspace, so they need no link code. */
    public function memberFor(ChannelAccount $account, ?string $email): ?User
    {
        if (($account->settings['platform'] ?? false) !== true || $email === null || $email === '') {
            return null;
        }

        $user = User::query()->where('email', Str::lower($email))->whereNotNull('email_verified_at')->first();

        return $user instanceof User && $account->workspace->roleOf($user) !== null ? $user : null;
    }

    /** Get the workspace the member last worked in, else the first one they belong to. */
    private function workspaceOf(User $user): ?Workspace
    {
        $current = $user->currentWorkspace;

        if ($current instanceof Workspace && $current->roleOf($user) instanceof Role) {
            return $current;
        }

        return $user->workspaces()->oldest('workspace_members.created_at')->first() ?? Workspace::query()->where('owner_id', $user->id)->oldest()->first();
    }
}
