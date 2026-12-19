<?php

declare(strict_types=1);

namespace App\Console\Commands\Triggers;

use App\Enums\Triggers\TriggerType;
use App\Models\Triggers\ProviderEvent;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerEvent;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Delete old trigger events, emptying a polling trigger's instead since they mark what it has seen. */
#[Signature('triggers:prune-events')]
#[Description('Delete trigger events older than the retention window, emptying polling events instead')]
final class PruneTriggerEventsCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $chunk = max(1, config()->integer('triggers.prune_chunk'));
        $cutoff = now()->subDays(max(1, config()->integer('triggers.events_retention_days')));
        $polling = Trigger::query()->where('type', TriggerType::Polling)->select('id');
        $compacted = 0;
        $deleted = 0;

        do {
            $ids = TriggerEvent::query()->where('created_at', '<', $cutoff)->whereIn('trigger_id', $polling)
                ->where(fn (Builder $events): Builder => $events->whereNotNull('payload')->orWhereNotNull('headers')->orWhereNotNull('payload_snippet'))
                ->limit($chunk)->pluck('id');
            $compacted += TriggerEvent::query()->whereKey($ids)->update(['payload' => null, 'headers' => null, 'payload_snippet' => null]);
        } while ($ids->count() === $chunk);

        do {
            $ids = TriggerEvent::query()->where('created_at', '<', $cutoff)->whereNotIn('trigger_id', $polling)->limit($chunk)->pluck('id');
            $deleted += Cast::int(TriggerEvent::query()->whereKey($ids)->delete());
        } while ($ids->count() === $chunk);

        $inboxCutoff = now()->subDays(max(1, config()->integer('triggers.provider_events_retention_days')));
        $inbox = 0;

        do {
            $ids = ProviderEvent::query()->where('received_at', '<', $inboxCutoff)->limit($chunk)->pluck('id');
            $inbox += Cast::int(ProviderEvent::query()->whereKey($ids)->delete());
        } while ($ids->count() === $chunk);

        $this->components->info("Deleted {$deleted} and emptied {$compacted} trigger events, and deleted {$inbox} provider events.");

        return self::SUCCESS;
    }
}
