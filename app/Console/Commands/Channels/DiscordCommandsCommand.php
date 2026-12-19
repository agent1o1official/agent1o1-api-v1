<?php

declare(strict_types=1);

namespace App\Console\Commands\Channels;

use App\Enums\Channels\ChannelKind;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\Drivers\DiscordDriver;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Give every installed Discord server the current `/ask` and `/agents` commands, as after they change; new installs get them on their own. */
#[Signature('channels:discord-commands')]
#[Description('Register the current Discord slash commands in every installed server')]
final class DiscordCommandsCommand extends Command
{
    /** Execute the console command. */
    public function handle(DiscordDriver $discord): int
    {
        $registered = 0;
        $failed = 0;

        ChannelAccount::query()->where('kind', ChannelKind::Discord)->whereNotNull('external_id')->eachById(function (ChannelAccount $account) use ($discord, &$registered, &$failed): void {
            if ($discord->registerCommands(Cast::string($account->external_id))) {
                $registered++;

                return;
            }

            $this->components->warn("{$account->name}: Discord refused the commands.");
            $failed++;
        });

        $this->components->info("Registered the commands in {$registered} Discord servers".($failed > 0 ? "; {$failed} failed." : '.'));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
