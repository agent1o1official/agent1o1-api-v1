<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Contracts\Channels\ChannelDriver;
use App\Enums\Channels\ChannelKind;
use App\Exceptions\Channels\ChannelUnavailable;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\Drivers\DiscordDriver;
use App\Services\Channels\Drivers\EmailDriver;
use App\Services\Channels\Drivers\SlackDriver;
use App\Services\Channels\Drivers\SmsDriver;
use App\Services\Channels\Drivers\TeamsDriver;
use App\Services\Channels\Drivers\TelegramDriver;
use App\Services\Channels\Drivers\WebDriver;
use App\Services\Channels\Drivers\WhatsAppDriver;
use Illuminate\Support\Manager;
use InvalidArgumentException;

/** Pick the driver for a messaging service; a service with none yet is unavailable. */
final class ChannelManager extends Manager
{
    /** Get the default driver's name; there is none, every call names its service. */
    public function getDefaultDriver(): string
    {
        throw new InvalidArgumentException('Name the channel to use.');
    }

    /**
     * Get the driver for a service.
     *
     * @throws ChannelUnavailable
     */
    public function for(ChannelKind $kind): ChannelDriver
    {
        try {
            $driver = $this->driver($kind->value);
        } catch (InvalidArgumentException) {
            throw new ChannelUnavailable($kind);
        }

        return $driver instanceof ChannelDriver ? $driver : throw new ChannelUnavailable($kind);
    }

    /** Get the address an account's service calls, secret included. */
    public function webhookUrl(ChannelAccount $account): string
    {
        return route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);
    }

    /**
     * Get what a member pastes into the account's service themselves; null when connecting it did so, or it uses the platform's app.
     *
     * @return ?array{webhook_url: string, verify_token: string}
     */
    public function manualSetup(ChannelAccount $account): ?array
    {
        if ($account->usesPlatformApp() || ! $this->for($account->kind)->capabilities()->manualWebhook) {
            return null;
        }

        return ['webhook_url' => $this->webhookUrl($account), 'verify_token' => $account->webhook_secret];
    }

    /** Create the Telegram driver. */
    protected function createTelegramDriver(): ChannelDriver
    {
        return new TelegramDriver;
    }

    /** Create the Teams driver. */
    protected function createTeamsDriver(): ChannelDriver
    {
        return new TeamsDriver;
    }

    /** Create the Discord driver. */
    protected function createDiscordDriver(): ChannelDriver
    {
        return new DiscordDriver;
    }

    /** Create the email driver. */
    protected function createEmailDriver(): ChannelDriver
    {
        return new EmailDriver(new SenderProof, new PlatformEmail);
    }

    /** Create the SMS driver. */
    protected function createSmsDriver(): ChannelDriver
    {
        return new SmsDriver(new PlatformSms);
    }

    /** Create the Slack driver. */
    protected function createSlackDriver(): ChannelDriver
    {
        return new SlackDriver;
    }

    /** Create the WhatsApp driver. */
    protected function createWhatsappDriver(): ChannelDriver
    {
        return new WhatsAppDriver;
    }

    /** Create the chat page driver. */
    protected function createWebDriver(): ChannelDriver
    {
        return new WebDriver;
    }

    /** Determine whether a service has a driver. */
    public function supports(ChannelKind $kind): bool
    {
        return isset($this->customCreators[$kind->value]) || method_exists($this, 'create'.ucfirst($kind->value).'Driver');
    }
}
