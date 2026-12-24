<?php

declare(strict_types=1);

namespace App\Console\Commands\Integrations;

use App\Services\Integrations\Registry\NodeDiscovery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

/** Remove the node cache file. */
#[Signature('nodes:clear')]
#[Description('Remove the node cache file')]
final class NodesClearCommand extends Command
{
    /** Execute the console command. */
    public function handle(Filesystem $files): int
    {
        $files->delete(NodeDiscovery::cachePath());

        $this->components->info('Node cache cleared.');

        return self::SUCCESS;
    }
}
