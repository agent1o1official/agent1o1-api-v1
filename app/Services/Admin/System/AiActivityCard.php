<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Laravel\Pulse\Livewire\Card;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Url;
use stdClass;

/** Show on the Pulse dashboard what AiActivityRecorder records: each model's steps, speed, cache use and failovers, or each tool's calls and failures. */
#[Lazy]
final class AiActivityCard extends Card
{
    #[Url(as: 'ai-activity')]
    public string $show = 'models';

    /** Draw the card. */
    public function render(): View
    {
        [$entries, $time, $runAt] = $this->remember(fn (): Collection => $this->show === 'tools' ? $this->tools() : $this->models(), $this->show);

        return view('pulse.ai-activity', ['entries' => $entries, 'time' => $time, 'runAt' => $runAt]);
    }

    /**
     * Get the models used.
     *
     * @return Collection<int, stdClass>
     */
    private function models(): Collection
    {
        $read = $this->aggregate('ai_input_tokens', 'sum')->pluck('sum', 'key');
        $cached = $this->aggregate('ai_cache_read_tokens', 'sum')->pluck('sum', 'key');
        $failovers = $this->aggregate('ai_failover', 'count')->pluck('count', 'key');

        return $this->busiest('ai_step', function (string $key) use ($read, $cached, $failovers): array {
            $input = Cast::int($read->get($key) ?? 0);

            return ['cache_hit_rate' => $input > 0 ? (int) round(Cast::int($cached->get($key) ?? 0) / $input * 100) : null, 'failovers' => Cast::int($failovers->get($key) ?? 0)];
        });
    }

    /**
     * Get the tools called.
     *
     * @return Collection<int, stdClass>
     */
    private function tools(): Collection
    {
        $failures = $this->aggregate('ai_tool_failure', 'count')->pluck('count', 'key');

        return $this->busiest('ai_tool', fn (string $key): array => ['failures' => Cast::int($failures->get($key) ?? 0)]);
    }

    /**
     * Get a kind of record by key, the most frequent first, with more about each.
     *
     * @param  callable(string): array<string, mixed>  $more
     *
     * @return Collection<int, stdClass>
     */
    private function busiest(string $type, callable $more): Collection
    {
        return $this->aggregate($type, ['count', 'avg', 'max'], 'count')->map(function (mixed $row) use ($more): stdClass {
            $row = is_object($row) ? get_object_vars($row) : [];
            $key = Cast::string($row['key'] ?? '');

            return (object) ['key' => $key, 'count' => Cast::int($row['count'] ?? 0), 'avg' => (int) round(Cast::float($row['avg'] ?? 0)), 'max' => Cast::int($row['max'] ?? 0), ...$more($key)];
        })->values();
    }
}
