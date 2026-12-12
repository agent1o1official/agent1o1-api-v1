<?php

declare(strict_types=1);

namespace App\Console\Commands\Integrations;

use App\Services\Integrations\Registry\NodeDiscovery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

/** Write the node cache file, so production never scans for nodes. */
#[Signature('nodes:cache')]
#[Description('Cache the list of nodes')]
final class NodesCacheCommand extends Command
{
    /** Execute the console command. */
    public function handle(NodeDiscovery $discovery, Filesystem $files): int
    {
        $manifest = $discovery->discover();

        $files->put(NodeDiscovery::cachePath(), json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $this->components->info(count($manifest['nodes']).' nodes and '.count($manifest['options']).' option lists cached.');

        return self::SUCCESS;
    }
}
