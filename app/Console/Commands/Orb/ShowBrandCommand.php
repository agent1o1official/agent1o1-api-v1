<?php

declare(strict_types=1);

namespace App\Console\Commands\Orb;

use App\Services\Orb\Brand\OrbBrand;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Show Orb's brand as the apps will get it. */
#[Signature('orb:brand-show')]
#[Description('Show the Orb brand the apps receive')]
final class ShowBrandCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $this->line((string) json_encode(OrbBrand::toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
