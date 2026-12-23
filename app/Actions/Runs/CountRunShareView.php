<?php

declare(strict_types=1);

namespace App\Actions\Runs;

use App\Models\Runs\RunShare;

/** Count one more view of a shared run. */
final readonly class CountRunShareView
{
    /** Count it, and note when. */
    public function handle(RunShare $share): void
    {
        RunShare::query()->whereKey($share->id)->increment('view_count', 1, ['last_viewed_at' => now()]);
    }
}
