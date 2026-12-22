<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Enums\Runs\RunStatus;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageEvent;
use App\Models\Pages\PageSubmission;
use App\Models\Runs\Run;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\Engine\RunWaiting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * How a page is doing: views, starts, runs and how they end, and badge clicks, overall, by day, and per version while an A/B test runs.
 *
 * A visitor is the random id the page keeps in their browser (X-Page-Visitor),
 * a member's id, or else their address and browser, always stored as a hash
 * keyed to the page, so no one can be followed from page to page.
 *
 * @phpstan-type Counts array{views: int, starts: int, badge_clicks: int, submissions: int, completed: int, failed: int, start_rate: ?float, conversion_rate: ?float, completion_rate: ?float, avg_duration_seconds: ?float}
 * @phpstan-type Filters array{status?: ?string, variant?: ?string, include_tests?: bool, from?: ?string, to?: ?string}
 */
final readonly class PageInsights
{
    /**
     * Create a new service instance.
     */
    public function __construct(private RunWaiting $waiting) {}

    public const string VISITOR_HEADER = 'X-Page-Visitor';

    /** @var array<string, list<RunStatus>> */
    public const array STATUSES = [
        'completed' => [RunStatus::Completed],
        'failed' => [RunStatus::Failed, RunStatus::Cancelled],
        'running' => [RunStatus::Pending, RunStatus::Running],
        'waiting' => [RunStatus::AwaitingApproval, RunStatus::AwaitingCallback],
    ];

    /** @var array<string, string> */
    private const array EVENT_TALLIES = [PageEvent::VIEW => 'views', PageEvent::START => 'starts', PageEvent::BADGE_CLICK => 'badge_clicks'];

    /** Get the hash a visitor is counted under on a page. */
    public function visitor(Page $page, Request $request, ?User $user = null): string
    {
        $sent = Cast::string($request->header(self::VISITOR_HEADER));
        $id = $user->id ?? (preg_match('/^[A-Za-z0-9-]{8,64}$/', $sent) === 1 ? $sent : $request->ip().'|'.$request->userAgent());

        return hash_hmac('sha256', "{$page->id}|{$id}", config()->string('app.key'));
    }

    /** Get the version a visitor sees: the same one for as long as the test runs. */
    public function variantFor(Page $page, string $visitor): string
    {
        if (! $page->isTestingVariant()) {
            return 'a';
        }

        return hexdec(substr($visitor, 0, 7)) % 100 < $page->variant_split ? 'b' : 'a';
    }

    /** Count an event, once per visitor per day. */
    public function record(Page $page, string $type, string $variant, string $visitor): void
    {
        PageEvent::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'page_id' => $page->id,
            'variant' => $variant,
            'type' => $type,
            'visitor_hash' => $visitor,
            'day' => now()->toDateString(),
            'created_at' => now(),
        ]);
    }

    /**
     * Sum up the last days.
     *
     * @return array{range: array{from: string, to: string, days: int}, totals: Counts, daily: list<array<string, mixed>>, variants: list<array<string, mixed>>}
     */
    public function summary(Page $page, int $days, bool $includeTests): array
    {
        $from = today()->subDays($days - 1);
        /** @var array<string, array<string, array<string, mixed>>> $tally */
        $tally = [];

        foreach ($page->events()->where('day', '>=', $from->toDateString())->selectRaw('day, variant, type, count(*) as total')->groupBy('day', 'variant', 'type')->get() as $row) {
            $key = self::EVENT_TALLIES[$row->type] ?? null;

            if ($key !== null) {
                $tally[$row->day->toDateString()][$row->variant][$key] = Cast::int($row->getAttribute('total'));
            }
        }

        foreach ($this->submissions($page, ['include_tests' => $includeTests, 'from' => $from->toDateString()])->with('run:id,status,started_at,finished_at')->lazy(500) as $submission) {
            $cell = $tally[$submission->created_at?->toDateString() ?? ''][$submission->variant] ?? [];
            $cell['submissions'] = Cast::int($cell['submissions'] ?? 0) + 1;
            $run = $submission->run;

            if ($run instanceof Run && $run->status === RunStatus::Completed) {
                $cell['completed'] = Cast::int($cell['completed'] ?? 0) + 1;

                if ($run->started_at !== null && $run->finished_at !== null) {
                    $cell['durations'] = [...Cast::array($cell['durations'] ?? []), $run->started_at->diffInSeconds($run->finished_at)];
                }
            } elseif (! $run instanceof Run || in_array($run->status, self::STATUSES['failed'], true)) {
                $cell['failed'] = Cast::int($cell['failed'] ?? 0) + 1;
            }

            $tally[$submission->created_at?->toDateString() ?? ''][$submission->variant] = $cell;
        }

        $daily = [];

        for ($day = $from; $day->lte(today()); $day = $day->addDay()) {
            $date = $day->toDateString();
            $daily[] = ['date' => $date, ...array_diff_key($this->counts(array_values($tally[$date] ?? [])), ['avg_duration_seconds' => true])];
        }

        $byVariant = ['a' => [], 'b' => []];

        foreach ($tally as $variants) {
            foreach ($variants as $variant => $cell) {
                $byVariant[$variant === 'b' ? 'b' : 'a'][] = $cell;
            }
        }

        return [
            'range' => ['from' => $from->toDateString(), 'to' => now()->toDateString(), 'days' => $days],
            'totals' => $this->counts([...$byVariant['a'], ...$byVariant['b']]),
            'daily' => $daily,
            'variants' => $page->isTestingVariant() || $byVariant['b'] !== [] ? [['variant' => 'a', ...$this->counts($byVariant['a'])], ['variant' => 'b', ...$this->counts($byVariant['b'])]] : [],
        ];
    }

    /**
     * Get a page's submissions narrowed by filters, newest first.
     *
     * @param  Filters  $filters
     *
     * @return HasMany<PageSubmission, Page>
     */
    public function submissions(Page $page, array $filters): HasMany
    {
        $status = $filters['status'] ?? null;
        $statuses = $status === null ? null : (self::STATUSES[$status] ?? null);

        return $page->submissions()
            ->when(! ($filters['include_tests'] ?? true), fn (Builder $query): Builder => $query->where('is_test', false))
            ->when(in_array($filters['variant'] ?? null, ['a', 'b'], true), fn (Builder $query): Builder => $query->where('variant', $filters['variant'] ?? 'a'))
            ->when(filled($filters['from'] ?? null), fn (Builder $query): Builder => $query->where('created_at', '>=', CarbonImmutable::parse(Cast::string($filters['from'] ?? ''))->startOfDay()))
            ->when(filled($filters['to'] ?? null), fn (Builder $query): Builder => $query->where('created_at', '<=', CarbonImmutable::parse(Cast::string($filters['to'] ?? ''))->endOfDay()))
            ->when($statuses !== null, fn (Builder $query): Builder => $query->where(function (Builder $query) use ($status, $statuses): void {
                $query->whereHas('run', fn (Builder $run) => match ($status) {
                    'waiting' => $this->waiting->constrain($run),
                    'running' => $run->whereIn('status', $statuses ?? [])->whereNot(fn (Builder $waiting) => $this->waiting->constrain($waiting)),
                    default => $run->whereIn('status', $statuses ?? []),
                });

                if ($status === 'failed') {
                    $query->orWhereNull('run_id');
                }
            }))
            ->latest()
            ->latest('id');
    }

    /**
     * Get totals and rates over a set of tallies.
     *
     * @param  array<int, array<string, mixed>>  $cells
     *
     * @return Counts
     */
    private function counts(array $cells): array
    {
        $sum = fn (string $key): int => array_sum(array_map(fn (array $cell): int => Cast::int($cell[$key] ?? 0), $cells));
        $durations = [];

        foreach ($cells as $cell) {
            foreach (Cast::array($cell['durations'] ?? []) as $duration) {
                $durations[] = Cast::float($duration);
            }
        }

        [$views, $starts, $submissions, $completed] = [$sum('views'), $sum('starts'), $sum('submissions'), $sum('completed')];

        return [
            'views' => $views,
            'starts' => $starts,
            'badge_clicks' => $sum('badge_clicks'),
            'submissions' => $submissions,
            'completed' => $completed,
            'failed' => $sum('failed'),
            'start_rate' => $views > 0 ? round($starts / $views, 4) : null,
            'conversion_rate' => $views > 0 ? round($submissions / $views, 4) : null,
            'completion_rate' => $submissions > 0 ? round($completed / $submissions, 4) : null,
            'avg_duration_seconds' => $durations === [] ? null : round(array_sum($durations) / count($durations), 1),
        ];
    }
}
