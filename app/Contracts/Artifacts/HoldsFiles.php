<?php

declare(strict_types=1);

namespace App\Contracts\Artifacts;

/** Something that keeps the ids of files it was sent, so pruning leaves those files alone; tag implementations with this interface. */
interface HoldsFiles
{
    /**
     * Get which of these artifact ids are still named.
     *
     * @param  list<string>  $ids
     *
     * @return list<string>
     */
    public function stillNamed(array $ids): array;
}
