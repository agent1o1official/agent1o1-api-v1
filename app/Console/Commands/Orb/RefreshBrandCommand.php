<?php

declare(strict_types=1);

namespace App\Console\Commands\Orb;

use App\Events\Orb\BrandChanged;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Push Orb's brand to every open app after a change to the brand settings. */
#[Signature('orb:brand-refresh')]
#[Description('Send the current Orb brand to every open app')]
final class RefreshBrandCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        event(new BrandChanged);
        $this->info('Sent the brand to open apps. Apps that are closed pick it up within five minutes.');

        return self::SUCCESS;
    }
}
