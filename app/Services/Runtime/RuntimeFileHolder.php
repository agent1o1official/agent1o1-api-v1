<?php

declare(strict_types=1);

namespace App\Services\Runtime;

use App\Contracts\Artifacts\HoldsFiles;
use App\Models\Runtime\Message;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;

/** Name the files still attached to messages in runtime conversations. */
final readonly class RuntimeFileHolder implements HoldsFiles
{
    /**
     * Get which of these artifact ids are still named.
     *
     * @param  list<string>  $ids
     *
     * @return list<string>
     */
    public function stillNamed(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $attached = Message::query()
            ->where(function (Builder $query) use ($ids): void {
                foreach ($ids as $id) {
                    $query->orWhereJsonContains('attachments', $id);
                }
            })
            ->pluck('attachments')
            ->flatten()
            ->all();

        return array_values(array_intersect($ids, Cast::strings($attached)));
    }
}
