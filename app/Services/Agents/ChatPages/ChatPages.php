<?php

declare(strict_types=1);

namespace App\Services\Agents\ChatPages;

use App\Enums\Agents\DeploymentStatus;
use App\Enums\Billing\Feature;
use App\Enums\Channels\ChannelKind;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentDeployment;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\Drivers\WebDriver;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * An agent's public chat page: its link, its settings and who may use it.
 *
 * A page is a web channel account with the agent deployed on it, so pausing,
 * monthly credits, the fallback message and handing off to a person work as
 * on any channel. Its settings sit on the account: title, greeting, password,
 * whether visitors may set off actions or send files, the daily message
 * limit, and the badge, which only a plan that removes branding can hide.
 */
final readonly class ChatPages
{
    public const string ACCESS_HEADER = 'X-Page-Access';

    public const string VISITOR_HEADER = 'X-Visitor-Token';

    private const int ACCESS_HOURS = 12;

    /** Find the live page at a link. */
    public function find(string $slug): ?AgentDeployment
    {
        $account = ChannelAccount::query()->where('kind', ChannelKind::Web)->where('external_id', Str::lower($slug))->first();

        if (! $account instanceof ChannelAccount || ! $account->isActive() || $account->workspace->isSuspended()) {
            return null;
        }

        $page = AgentDeployment::query()->with(['agent', 'workspace'])->where('channel_account_id', $account->id)->where('status', DeploymentStatus::Active)->first();

        return $page instanceof AgentDeployment && ! $page->agent->trashed() ? $page->setRelation('channelAccount', $account) : null;
    }

    /** Find an agent's page, live or not. */
    public function ofAgent(Agent $agent): ?AgentDeployment
    {
        return AgentDeployment::query()->with('channelAccount')->where('agent_id', $agent->id)->whereHas('channelAccount', fn (Builder $account): Builder => $account->where('kind', ChannelKind::Web))->first();
    }

    /** Get a page's public address. */
    public function url(AgentDeployment $page): string
    {
        return rtrim(config()->string('app.frontend_url'), '/')."/a/{$page->channelAccount->external_id}";
    }

    /** Suggest a free link from an agent's name. */
    public function suggestSlug(Agent $agent): string
    {
        $base = trim(Str::limit(Str::slug($agent->name), 50, ''), '-');
        $base = strlen($base) >= 3 && ! in_array($base, WebDriver::RESERVED, true) ? $base : trim("agent-{$base}", '-');
        $taken = ChannelAccount::query()->where('kind', ChannelKind::Web)->whereLike('external_id', "{$base}%")->pluck('external_id')->all();

        for ($n = 1; $n <= 50; $n++) {
            $slug = $n === 1 ? $base : "{$base}-{$n}";

            if (! in_array($slug, $taken, true)) {
                return $slug;
            }
        }

        return $base.'-'.Str::lower(Str::random(6));
    }

    /**
     * Change a page's settings; a password is stored hashed, and an empty one removes it.
     *
     * @param  array<string, mixed>  $changes
     */
    public function configure(ChannelAccount $account, array $changes): void
    {
        $settings = $account->settings ?? [];

        foreach (['title', 'greeting', 'allow_actions', 'allow_attachments', 'daily_message_limit', 'show_branding'] as $key) {
            if (array_key_exists($key, $changes)) {
                $settings[$key] = $changes[$key];
            }
        }

        if (array_key_exists('password', $changes)) {
            $password = Cast::string($changes['password'] ?? '');
            $settings['password_hash'] = $password === '' ? null : Hash::make($password);
        }

        $account->update(['settings' => $settings]);
    }

    /**
     * Get a page's settings as its owner sees them.
     *
     * @return array<string, mixed>
     */
    public function settings(AgentDeployment $page): array
    {
        return [
            'title' => $this->setting($page, 'title'),
            'greeting' => $this->setting($page, 'greeting'),
            'has_password' => $this->needsPassword($page),
            'allow_actions' => $this->allowsActions($page->channelAccount),
            'allow_attachments' => $this->allowsFiles($page),
            'daily_message_limit' => $this->dailyLimit($page),
            'show_branding' => $this->showsBranding($page),
            'can_remove_branding' => $this->canRemoveBranding($page),
        ];
    }

    /** Get the title visitors see: its own, else the agent's name. */
    public function title(AgentDeployment $page): string
    {
        return Cast::string($this->setting($page, 'title') ?? $page->agent->name);
    }

    /** Get the greeting shown before the first message. */
    public function greeting(AgentDeployment $page): ?string
    {
        $greeting = $this->setting($page, 'greeting');

        return is_string($greeting) && $greeting !== '' ? $greeting : null;
    }

    /** Determine whether visitors may set off actions, each still decided by the team; otherwise the agent only reads. */
    public function allowsActions(ChannelAccount $account): bool
    {
        return ($account->settings['allow_actions'] ?? false) === true;
    }

    /** Determine whether visitors may send files; on unless switched off. */
    public function allowsFiles(AgentDeployment $page): bool
    {
        return $this->setting($page, 'allow_attachments') !== false;
    }

    /** Get the messages the page answers a day: its own limit, never above the platform's. */
    public function dailyLimit(AgentDeployment $page): int
    {
        $platform = config()->integer('channels.web.daily_message_limit');
        $own = $this->setting($page, 'daily_message_limit');

        return is_numeric($own) ? max(1, min($platform, (int) $own)) : $platform;
    }

    /** Determine whether the workspace's plan lets its pages hide the badge. */
    public function canRemoveBranding(AgentDeployment $page): bool
    {
        return $page->workspace->currentPlan()?->hasFeature(Feature::RemoveBranding) ?? false;
    }

    /** Determine whether the badge shows. */
    public function showsBranding(AgentDeployment $page): bool
    {
        return $this->setting($page, 'show_branding') !== false || ! $this->canRemoveBranding($page);
    }

    /** Determine whether visitors must enter a password first. */
    public function needsPassword(AgentDeployment $page): bool
    {
        return $this->passwordHash($page) !== '';
    }

    /** Get a token that opens the page for a while, or null for a wrong password. */
    public function unlock(AgentDeployment $page, string $password): ?string
    {
        if (! $this->needsPassword($page) || ! Hash::check($password, $this->passwordHash($page))) {
            return null;
        }

        return $this->seal(['page' => $page->id, 'password' => $this->fingerprint($page), 'expires' => now()->addHours(self::ACCESS_HOURS)->getTimestamp()]);
    }

    /** Determine whether a token opens the page; a new password asks everyone again. */
    public function isUnlocked(AgentDeployment $page, ?string $token): bool
    {
        if (! $this->needsPassword($page)) {
            return true;
        }

        $access = $this->open($token);

        return ($access['page'] ?? null) === $page->id && Cast::int($access['expires'] ?? 0) > now()->getTimestamp() && hash_equals($this->fingerprint($page), Cast::string($access['password'] ?? ''));
    }

    /** Get the token a visitor holds for their own conversation. */
    public function visitorToken(AgentDeployment $page, string $threadKey): string
    {
        return $this->seal(['page' => $page->id, 'thread' => $threadKey]);
    }

    /** Get the conversation a visitor's token is for, when it is for this page. */
    public function threadFor(AgentDeployment $page, ?string $token): ?string
    {
        $visitor = $this->open($token);

        return ($visitor['page'] ?? null) === $page->id && is_string($visitor['thread'] ?? null) ? $visitor['thread'] : null;
    }

    /** Get one of the page's settings. */
    private function setting(AgentDeployment $page, string $key): mixed
    {
        return $page->channelAccount->settings[$key] ?? null;
    }

    /** Get the stored password hash, or an empty string. */
    private function passwordHash(AgentDeployment $page): string
    {
        return Cast::string($this->setting($page, 'password_hash') ?? '');
    }

    /** Tie an unlock to the password it was made with. */
    private function fingerprint(AgentDeployment $page): string
    {
        return hash('sha256', $this->passwordHash($page));
    }

    /**
     * Encrypt a token's contents.
     *
     * @param  array<string, mixed>  $contents
     */
    private function seal(array $contents): string
    {
        return Crypt::encryptString(json_encode($contents, JSON_THROW_ON_ERROR));
    }

    /**
     * Read a token, or nothing when it isn't one of ours.
     *
     * @return array<string, mixed>
     */
    private function open(?string $token): array
    {
        if ($token === null || $token === '') {
            return [];
        }

        try {
            return Cast::array(json_decode(Crypt::decryptString($token), true));
        } catch (DecryptException) {
            return [];
        }
    }
}
