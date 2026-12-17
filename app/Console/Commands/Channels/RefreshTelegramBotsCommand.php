<?php

declare(strict_types=1);

namespace App\Console\Commands\Channels;

use App\Enums\Channels\ChannelKind;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\Drivers\TelegramDriver;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Point every connected Telegram bot at this app's current address, as after a move to a new domain, keeping the
 * messages waiting for each; then list the accounts whose address was pasted into their platform by hand.
 */
#[Signature('channels:telegram-refresh')]
#[Description('Point every Telegram bot at the app\'s current address, and list accounts whose address must be pasted again')]
final class RefreshTelegramBotsCommand extends Command
{
    /** Execute the console command. */
    public function handle(TelegramDriver $telegram, ChannelManager $channels): int
    {
        $refreshed = 0;
        $failed = 0;

        ChannelAccount::query()->where('kind', ChannelKind::Telegram)->eachById(function (ChannelAccount $account) use ($telegram, &$refreshed, &$failed): void {
            try {
                $telegram->repoint($account, $this->url($account));
                $refreshed++;
            } catch (Throwable $exception) {
                $this->components->warn("{$account->name}: {$exception->getMessage()}");
                $failed++;
            }
        });

        $this->components->info("Pointed {$refreshed} Telegram bots at ".config()->string('app.url').($failed > 0 ? "; {$failed} failed." : '.'));

        $manual = ChannelAccount::query()->whereNot('kind', ChannelKind::Telegram)->get()
            ->filter(fn (ChannelAccount $account): bool => $channels->supports($account->kind) && $channels->for($account->kind)->capabilities()->manualWebhook && ($account->settings['platform'] ?? false) !== true);

        if ($manual->isNotEmpty()) {
            $this->components->warn('These accounts were set up by pasting an address into their platform. Paste the current one again:');

            foreach ($manual as $account) {
                $this->line("    {$account->kind->value} · {$account->name}: {$this->url($account)}");
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** Get the account's webhook address. */
    private function url(ChannelAccount $account): string
    {
        return route('hooks.channels', ['account' => $account->id, 'secret' => $account->webhook_secret]);
    }
}
