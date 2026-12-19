<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\ChannelFile;
use App\Models\Channels\ChannelAccount;
use RuntimeException;

/** A driver that can fetch the files people send. */
interface DownloadsFiles
{
    /**
     * Get a file's bytes.
     *
     * @throws RuntimeException
     */
    public function download(ChannelAccount $account, ChannelFile $file): string;
}
