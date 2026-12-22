<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Channels\OutgoingMessage;
use App\Enums\Billing\Feature;
use App\Enums\Channels\ChannelAccountStatus;
use App\Enums\Channels\ChannelKind;
use App\Exceptions\Channels\PhoneLinkRefused;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Link a member's own mobile number to the workspace's SMS number: they enter it in the app and type back the code texted to it, and their texts are theirs from then on.
 *
 * The code is sent past the message log, so nobody reading the workspace's
 * conversations can use it. It is good for ten minutes and five guesses.
 */
final readonly class PhoneLinks
{
    public const string E164 = '/^\+[1-9]\d{6,14}$/';

    private const int CODE_MINUTES = 10;

    private const int GUESSES = 5;

    private const int CODES_PER_HOUR = 5;

    public function __construct(private ChannelManager $channels, private PlatformSms $platform) {}

    /**
     * Text a code to a number.
     *
     * @throws PhoneLinkRefused
     */
    public function start(Workspace $workspace, User $user, string $phone): void
    {
        $phone = (string) preg_replace('/[\s().-]/', '', $phone);

        if (preg_match(self::E164, $phone) !== 1) {
            throw new PhoneLinkRefused('Enter the number in international format, e.g. +14155550123.');
        }

        $account = ChannelAccount::query()->where('workspace_id', $workspace->id)->where('kind', ChannelKind::Sms)->where('status', ChannelAccountStatus::Active)->where(fn (Builder $query): Builder => $query->whereNull('settings->platform')->orWhere('settings->platform', false))->oldest()->first()
            ?? $this->platformAccount($workspace, $user);

        if (ChannelIdentity::query()->where('account_id', $account->id)->where('external_user_id', $phone)->whereNotNull('user_id')->where('user_id', '!=', $user->id)->exists()
            || ($this->platform->isPlatform($account) && $this->platform->linkedToSomeoneElse($phone, $user))) {
            throw new PhoneLinkRefused('That number is already linked to someone else.');
        }

        if (RateLimiter::tooManyAttempts("phone-link:minute:{$user->id}", 1)) {
            throw new PhoneLinkRefused('Wait a minute before asking for another code.');
        }

        if (RateLimiter::tooManyAttempts("phone-link:hour:{$user->id}", self::CODES_PER_HOUR) || RateLimiter::tooManyAttempts("phone-link:number:{$phone}", self::CODES_PER_HOUR)) {
            throw new PhoneLinkRefused('Too many codes this hour. Try again later.');
        }

        RateLimiter::hit("phone-link:minute:{$user->id}", 60);
        RateLimiter::hit("phone-link:hour:{$user->id}", 3600);
        RateLimiter::hit("phone-link:number:{$phone}", 3600);

        $code = (string) random_int(100000, 999999);
        $recipient = new ChannelConversation(['account_id' => $account->id, 'thread_key' => $phone, 'context' => ['to' => $phone]])->setRelation('account', $account);

        try {
            $this->channels->for(ChannelKind::Sms)->send($recipient, new OutgoingMessage('Your '.config()->string('app.name')." code is {$code}. It expires in ".self::CODE_MINUTES.' minutes.'));
        } catch (ConnectionException|RuntimeException $exception) {
            report($exception);

            throw new PhoneLinkRefused("We couldn't text that number. Check it and try again.", previous: $exception);
        }

        Cache::put($this->key($workspace, $user), ['account_id' => $account->id, 'phone' => $phone, 'code' => Hash::make($code)], now()->addMinutes(self::CODE_MINUTES));
        RateLimiter::clear($this->guesses($workspace, $user));
    }

    /**
     * Link the number once its code is typed back.
     *
     * @throws PhoneLinkRefused
     */
    public function confirm(Workspace $workspace, User $user, string $code): ChannelIdentity
    {
        $pending = Cast::array(Cache::get($this->key($workspace, $user)));

        if ($pending === [] || RateLimiter::hit($this->guesses($workspace, $user), self::CODE_MINUTES * 60) > self::GUESSES) {
            throw new PhoneLinkRefused('That code has expired. Ask for a new one.');
        }

        if (! Hash::check(trim($code), Cast::string($pending['code'] ?? ''))) {
            throw new PhoneLinkRefused('That code isn\'t right.');
        }

        Cache::forget($this->key($workspace, $user));
        $account = ChannelAccount::query()->where('workspace_id', $workspace->id)->find(Cast::string($pending['account_id'] ?? '')) ?? throw new PhoneLinkRefused('That SMS number is no longer connected.');
        $phone = Cast::string($pending['phone'] ?? '');
        $identity = ChannelIdentity::query()->firstOrCreate(['account_id' => $account->id, 'external_user_id' => $phone], ['phone' => $phone, 'display_name' => $user->name]);

        if ($identity->user_id !== null && $identity->user_id !== $user->id) {
            throw new PhoneLinkRefused('That number is already linked to someone else.');
        }

        $identity->forceFill(['user_id' => $user->id, 'linked_at' => now()])->save();
        ChannelConversation::query()->firstOrCreate(['account_id' => $account->id, 'thread_key' => $phone], ['workspace_id' => $workspace->id, 'identity_id' => $identity->id, 'context' => ['to' => $phone]]);

        return $identity->setRelation('account', $account);
    }

    /** Get the cache key of a member's pending code. */
    private function key(Workspace $workspace, User $user): string
    {
        return "phone-link:{$workspace->id}:{$user->id}";
    }

    /** Get the limiter key counting guesses at it. */
    private function guesses(Workspace $workspace, User $user): string
    {
        return "phone-link:guess:{$workspace->id}:{$user->id}";
    }

    /**
     * Get the platform's shared number for the member, on a plan that includes texting Orb.
     *
     * @throws PhoneLinkRefused
     */
    private function platformAccount(Workspace $workspace, User $user): ChannelAccount
    {
        if (! $this->platform->isConfigured()) {
            throw new PhoneLinkRefused('This workspace has no SMS number yet. Connect one in Channels first.');
        }

        if (! ($workspace->currentPlan()?->hasFeature(Feature::AssistantSms) ?? false)) {
            throw new PhoneLinkRefused('Texting Orb isn\'t part of this workspace\'s plan. Ask an admin to upgrade.');
        }

        return $this->platform->accountFor($workspace, $user);
    }
}
